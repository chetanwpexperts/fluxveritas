<?php
declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use App\Modules\Adjudication\Contracts\ContradictionAdjudication;
use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use App\Modules\Explanation\Contracts\ClaimExplanation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
$db = getenv('DB_DATABASE');
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('MAIL_MAILER') !== 'array'
    || !is_string($db) || !is_file($db) || basename($db) !== 'qa.sqlite'
    || !str_starts_with(basename(dirname($db)), 'outraq-qa-') || file_exists($root.'/.env')
    || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Disposable explanation fixture only');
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
    throw new RuntimeException('Explanation fixture case budget');
}
foreach ($cases as $case) {
    if (count($case['ops']) > 12) {
        throw new RuntimeException('Explanation fixture op budget');
    }
}

$result = ['cases' => []];
DB::beginTransaction();
try {
    $claims = app(ClaimGraph::class);
    $evidence = app(EvidenceProvenance::class);
    $adjudication = app(ContradictionAdjudication::class);
    $explanation = app(ClaimExplanation::class);
    foreach ($cases as $i => $case) {
        $clock = Carbon::parse('2026-12-07T12:00:00Z');
        Carbon::setTestNow($clock);
        $org = Organization::create(['name' => 'QA Explanation '.$i, 'slug' => 'qa-explanation-'.$i]);
        $user = new User(['name' => 'qa', 'email' => 'qa-explanation-'.$i.'@example.com', 'password' => 'secure-password-123']);
        $user->organization_id = $org->id;
        $user->role = 'owner';
        $user->is_active = true;
        $user->save();
        $claim = $claims->open($org->id, 'project', 1, 'delivery_risk', 'Synthetic claim.', $user->id);
        $labels = [];
        $lastLinked = null;
        $steps = [];
        $subject = 1000;
        foreach ($case['ops'] as $op) {
            try {
                switch ($op['op']) {
                    case 'link':
                        $eventId = DB::table('business_events')->insertGetId([
                            'organization_id' => $org->id, 'event_type' => 'rule.alert.created',
                            'subject_id' => $subject++, 'schema_version' => 1,
                            'occurred_at' => $clock->copy()->toDateTimeString(),
                        ]);
                        $snapshot = $evidence->captureBusinessEvent($org->id, $eventId);
                        $labels[$snapshot['identity']] = 'e'.count($labels);
                        $claims->linkEvidence($org->id, $claim['identity'], $snapshot['identity'], $op['relationship'], $user->id);
                        $lastLinked = $snapshot['identity'];
                        break;
                    case 'relink':
                        if ($lastLinked === null) {
                            throw new \LogicException('Nothing linked yet');
                        }
                        $claims->linkEvidence($org->id, $claim['identity'], $lastLinked, $op['relationship'], $user->id);
                        break;
                    case 'resolve':
                        $adjudication->resolve($org->id, $claim['identity'], $op['resolution'], 'Synthetic rationale.', $user->id);
                        break;
                    case 'revise':
                        $claims->revise($org->id, $claim['identity'], 'Revised statement.', $user->id);
                        break;
                    case 'retract':
                        $claims->retract($org->id, $claim['identity'], $user->id);
                        break;
                    case 'age':
                        DB::table('evidence_provenance')->where('organization_id', $org->id)
                            ->update(['captured_at' => $clock->copy()->utc()->subDays(45)->format('Y-m-d\TH:i:s\Z')]);
                        break;
                    case 'tick':
                        $clock = $clock->copy()->addHour();
                        Carbon::setTestNow($clock);
                        break;
                    default:
                        throw new RuntimeException('Unknown op');
                }
                $steps[] = ['ok' => true];
            } catch (\LogicException) {
                $steps[] = ['ok' => false];
            }
        }
        $explained = $explanation->explain($org->id, $claim['identity']);
        $reasons = [];
        foreach ($explained['reasons'] as $reason) {
            if ($reason['code'] === 'human_adjudication') {
                $reasons[] = ['code' => 'human_adjudication', 'resolution' => $reason['resolution']];
                continue;
            }
            $mapped = array_map(fn ($identity) => $labels[$identity] ?? 'unknown', $reason['evidence']);
            sort($mapped, SORT_STRING);
            $reasons[] = ['code' => $reason['code'], 'evidence' => $mapped];
        }
        $result['cases'][] = [
            'steps' => $steps,
            'conclusion' => $explained['conclusion'],
            'basis' => $explained['basis'],
            'version' => $explained['version'],
            'reasons' => $reasons,
            'caveats' => $explained['caveats'],
        ];
    }
} finally {
    DB::rollBack();
    Carbon::setTestNow();
}
echo json_encode($result, JSON_THROW_ON_ERROR);
