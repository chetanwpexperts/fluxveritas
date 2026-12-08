<?php
declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use App\Modules\Temporal\Contracts\HistoricalTruth;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
$db = getenv('DB_DATABASE');
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('MAIL_MAILER') !== 'array'
    || !is_string($db) || !is_file($db) || basename($db) !== 'qa.sqlite'
    || !str_starts_with(basename(dirname($db)), 'outraq-qa-') || file_exists($root.'/.env')
    || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Disposable temporal fixture only');
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $db) {
    throw new RuntimeException('Unexpected fixture environment');
}

$data = json_decode(stream_get_contents(STDIN, 262144), true, 512, JSON_THROW_ON_ERROR);
$cases = $data['cases'];
if (count($cases) > 150) {
    throw new RuntimeException('Temporal fixture case budget');
}
foreach ($cases as $case) {
    if (count($case['events']) > 8) {
        throw new RuntimeException('Temporal fixture event budget');
    }
}

$result = ['cases' => []];
DB::beginTransaction();
try {
    $claims = app(ClaimGraph::class);
    $evidence = app(EvidenceProvenance::class);
    $truth = app(HistoricalTruth::class);
    foreach ($cases as $i => $case) {
        $org = Organization::create(['name' => 'QA Temporal '.$i, 'slug' => 'qa-temporal-'.$i]);
        $user = new User(['name' => 'qa', 'email' => 'qa-temporal-'.$i.'@example.com', 'password' => 'secure-password-123']);
        $user->organization_id = $org->id;
        $user->role = 'owner';
        $user->is_active = true;
        $user->save();

        $claim = $claims->open($org->id, 'project', 1, 'delivery_risk', 'Statement v1.', $user->id);
        DB::table('claims')->where('id', $claims->rowId($org->id, $claim['identity']))
            ->update(['created_at' => $case['created_at']]);
        $subject = 1;
        foreach ($case['events'] as $event) {
            if ($event['op'] === 'revise') {
                $claims->revise($org->id, $claim['identity'], 'Statement v'.($event['version'] + 1).'.', $user->id);
                DB::table('claim_revisions')->where('claim_id', $claims->rowId($org->id, $claim['identity']))
                    ->where('version', $event['version'])->update(['changed_at' => $event['at']]);
            } elseif ($event['op'] === 'link') {
                $eventId = DB::table('business_events')->insertGetId([
                    'organization_id' => $org->id, 'event_type' => 'rule.alert.created',
                    'subject_id' => $subject++, 'schema_version' => 1, 'occurred_at' => $event['at'],
                ]);
                $snapshot = $evidence->captureBusinessEvent($org->id, $eventId);
                $claims->linkEvidence($org->id, $claim['identity'], $snapshot['identity'], $event['relationship'], $user->id);
                DB::table('claim_evidence_links')->where('evidence_identity', $snapshot['identity'])
                    ->update(['created_at' => $event['at']]);
                DB::table('evidence_provenance')->where('identity', $snapshot['identity'])
                    ->update(['captured_at' => str_replace(' ', 'T', $event['at']).'Z']);
            } else {
                throw new RuntimeException('Unknown event op');
            }
        }

        $queries = [];
        foreach ($case['queries'] as $asOf) {
            $out = $truth->asOf($org->id, $claim['identity'], new DateTimeImmutable($asOf, new DateTimeZone('UTC')));
            $queries[] = $out['existed']
                ? ['existed' => true, 'version_in_effect' => $out['version_in_effect'], 'statement' => $out['statement'],
                   'evidence_state' => $out['evidence_state'], 'evidence_counts' => $out['evidence_counts'], 'freshness' => $out['freshness']]
                : ['existed' => false];
        }
        $result['cases'][] = ['queries' => $queries];
    }
} finally {
    DB::rollBack();
}
echo json_encode($result, JSON_THROW_ON_ERROR);
