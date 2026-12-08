<?php
declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use App\Modules\Adjudication\Contracts\ContradictionAdjudication;
use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
$db = getenv('DB_DATABASE');
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('MAIL_MAILER') !== 'array'
    || !is_string($db) || !is_file($db) || basename($db) !== 'qa.sqlite'
    || !str_starts_with(basename(dirname($db)), 'outraq-qa-') || file_exists($root.'/.env')
    || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Disposable adjudication fixture only');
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
    throw new RuntimeException('Adjudication fixture case budget');
}
foreach ($cases as $case) {
    if (count($case['ops']) > 10) {
        throw new RuntimeException('Adjudication fixture op budget');
    }
}

$clock = Carbon::parse('2026-12-07T12:00:00Z');
Carbon::setTestNow($clock);
$result = ['cases' => []];
DB::beginTransaction();
try {
    $claims = app(ClaimGraph::class);
    $evidence = app(EvidenceProvenance::class);
    $adjudication = app(ContradictionAdjudication::class);
    foreach ($cases as $i => $case) {
        $org = Organization::create(['name' => 'QA Adjudication '.$i, 'slug' => 'qa-adjudication-'.$i]);
        $user = new User(['name' => 'qa', 'email' => 'qa-adjudication-'.$i.'@example.com', 'password' => 'secure-password-123']);
        $user->organization_id = $org->id;
        $user->role = 'owner';
        $user->is_active = true;
        $user->save();
        $claim = $claims->open($org->id, 'project', 1, 'delivery_risk', 'Synthetic claim.', $user->id);
        $steps = [];
        $subject = 1000;
        foreach ($case['ops'] as $op) {
            if ($op['op'] === 'contest') {
                foreach (['supports', 'contradicts'] as $relationship) {
                    $eventId = DB::table('business_events')->insertGetId([
                        'organization_id' => $org->id, 'event_type' => 'rule.alert.created',
                        'subject_id' => $subject++, 'schema_version' => 1,
                        'occurred_at' => $clock->copy()->toDateTimeString(),
                    ]);
                    $snapshot = $evidence->captureBusinessEvent($org->id, $eventId);
                    $claims->linkEvidence($org->id, $claim['identity'], $snapshot['identity'], $relationship, $user->id);
                }
                $steps[] = ['ok' => true];
            } elseif ($op['op'] === 'revise') {
                $claims->revise($org->id, $claim['identity'], 'Revised statement.', $user->id);
                $steps[] = ['ok' => true];
            } elseif ($op['op'] === 'resolve') {
                try {
                    $adjudication->resolve($org->id, $claim['identity'], $op['resolution'], 'Synthetic rationale.', $user->id);
                    $steps[] = ['ok' => true];
                } catch (\LogicException) {
                    $steps[] = ['ok' => false];
                }
            } else {
                throw new RuntimeException('Unknown op');
            }
        }
        $current = $adjudication->current($org->id, $claim['identity']);
        $history = $adjudication->history($org->id, $claim['identity']);
        $result['cases'][] = [
            'steps' => $steps,
            'current' => $current === null ? null : ['resolution' => $current['resolution']],
            'history' => array_map(fn ($h) => [
                'resolution' => $h['resolution'], 'claim_version' => $h['claim_version'], 'superseded' => $h['superseded'],
            ], $history),
        ];
    }
} finally {
    DB::rollBack();
    Carbon::setTestNow();
}
echo json_encode($result, JSON_THROW_ON_ERROR);
