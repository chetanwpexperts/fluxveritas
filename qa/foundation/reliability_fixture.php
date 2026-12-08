<?php
declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use App\Modules\Reliability\Contracts\ClaimReliability;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
$db = getenv('DB_DATABASE');
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('MAIL_MAILER') !== 'array'
    || !is_string($db) || !is_file($db) || basename($db) !== 'qa.sqlite'
    || !str_starts_with(basename(dirname($db)), 'outraq-qa-') || file_exists($root.'/.env')
    || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Disposable reliability fixture only');
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $db) {
    throw new RuntimeException('Unexpected fixture environment');
}

$data = json_decode(stream_get_contents(STDIN, 262144), true, 512, JSON_THROW_ON_ERROR);
$cases = $data['cases'];
if (count($cases) > 200) {
    throw new RuntimeException('Reliability fixture case budget');
}
foreach ($cases as $case) {
    if (count($case['links']) > 6) {
        throw new RuntimeException('Reliability fixture link budget');
    }
}

$clock = Carbon::parse('2026-12-07T12:00:00Z');
Carbon::setTestNow($clock);
$result = ['cases' => []];
DB::beginTransaction();
try {
    $claims = app(ClaimGraph::class);
    $evidence = app(EvidenceProvenance::class);
    $reliability = app(ClaimReliability::class);
    foreach ($cases as $i => $case) {
        $org = Organization::create(['name' => 'QA Reliability '.$i, 'slug' => 'qa-reliability-'.$i]);
        $user = new User(['name' => 'qa', 'email' => 'qa-reliability-'.$i.'@example.com', 'password' => 'secure-password-123']);
        $user->organization_id = $org->id;
        $user->role = 'owner';
        $user->is_active = true;
        $user->save();
        $claim = $claims->open($org->id, 'project', 1, 'delivery_risk', 'Synthetic claim.', $user->id);
        $identities = [];
        foreach ($case['links'] as $j => $link) {
            if (array_key_exists('duplicate_of', $link)) {
                $identity = $identities[$link['duplicate_of']];
            } else {
                $eventId = DB::table('business_events')->insertGetId([
                    'organization_id' => $org->id, 'event_type' => 'rule.alert.created',
                    'subject_id' => 1000 + $j, 'schema_version' => 1,
                    'occurred_at' => $clock->copy()->toDateTimeString(),
                ]);
                $snapshot = $evidence->captureBusinessEvent($org->id, $eventId);
                $identity = $snapshot['identity'];
                DB::table('evidence_provenance')->where('organization_id', $org->id)->where('identity', $identity)
                    ->update(['captured_at' => $clock->copy()->subDays($link['age_days'])->format('Y-m-d\TH:i:s\Z')]);
            }
            $identities[$j] = $identity;
            $claims->linkEvidence($org->id, $claim['identity'], $identity, $link['relationship'], $user->id);
        }
        $assessment = $reliability->assess($org->id, $claim['identity']);
        $result['cases'][] = [
            'coverage' => $assessment['coverage'],
            'freshness' => $assessment['freshness'],
            'verification_state' => $assessment['verification_state'],
        ];
    }
} finally {
    DB::rollBack();
    Carbon::setTestNow();
}
echo json_encode($result, JSON_THROW_ON_ERROR);
