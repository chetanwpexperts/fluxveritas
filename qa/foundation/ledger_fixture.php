<?php
declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use App\Modules\Governance\Contracts\AgentActionLedger;
use App\Modules\Identity\Contracts\AgentRegistry;
use App\Modules\Identity\Domain\AgentPolicy;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
$db = getenv('DB_DATABASE');
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('MAIL_MAILER') !== 'array'
    || !is_string($db) || !is_file($db) || basename($db) !== 'qa.sqlite'
    || !str_starts_with(basename(dirname($db)), 'outraq-qa-') || file_exists($root.'/.env')
    || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Disposable ledger fixture only');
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
    throw new RuntimeException('Ledger fixture case budget');
}
foreach ($cases as $case) {
    if (count($case['ops']) > 12) {
        throw new RuntimeException('Ledger fixture op budget');
    }
}

$result = ['cases' => []];
DB::beginTransaction();
try {
    $registry = app(AgentRegistry::class);
    $ledger = app(AgentActionLedger::class);
    foreach ($cases as $i => $case) {
        $org = Organization::create(['name' => 'QA Ledger '.$i, 'slug' => 'qa-ledger-'.$i]);
        $people = [];
        foreach (['owner', 'sponsor', 'principal'] as $who) {
            $user = new User(['name' => 'qa', 'email' => 'qa-ledger-'.$who.'-'.$i.'@example.com', 'password' => 'secure-password-123']);
            $user->organization_id = $org->id;
            $user->role = $who === 'owner' ? 'owner' : 'member';
            $user->is_active = true;
            $user->save();
            $people[$who] = $user;
        }
        $identity = $registry->register($org->id, 'qa-agent', 'QA agent', 'automation', ['claims.read', 'reports.read'], $people['sponsor']->id, $people['owner']->id)['identity'];
        $ghost = AgentPolicy::identity($org->id, 'qa-ghost');
        $steps = [];
        foreach ($case['ops'] as $op) {
            try {
                switch ($op['op']) {
                    case 'attempt':
                    case 'ghost':
                        $entry = $ledger->attempt($org->id, $op['op'] === 'ghost' ? $ghost : $identity, $op['scope'], 'qa.action',
                            null, null, ($op['op'] === 'attempt' && $op['principal']) ? $people['principal']->id : null);
                        $steps[] = ['decision' => $entry['decision'], 'reason' => $entry['reason']];
                        continue 2;
                    case 'suspend':
                        $registry->suspend($org->id, $identity, 'Synthetic reason.', $people['owner']->id);
                        break;
                    case 'reinstate':
                        $registry->reinstate($org->id, $identity, 'Synthetic reason.', $people['owner']->id);
                        break;
                    case 'revoke':
                        $registry->revoke($org->id, $identity, 'Synthetic reason.', $people['owner']->id);
                        break;
                    case 'sponsor_off':
                    case 'sponsor_on':
                        $people['sponsor']->is_active = $op['op'] === 'sponsor_on';
                        $people['sponsor']->save();
                        break;
                    case 'principal_off':
                    case 'principal_on':
                        $people['principal']->is_active = $op['op'] === 'principal_on';
                        $people['principal']->save();
                        break;
                    default:
                        throw new RuntimeException('Unknown op');
                }
                $steps[] = ['ok' => true];
            } catch (\LogicException) {
                $steps[] = ['ok' => false];
            }
        }
        $tamper = $case['tamper'];
        if ($tamper !== null) {
            $target = DB::table('agent_action_ledger')->where('organization_id', $org->id)->where('sequence', (int) $tamper['at']);
            if ($tamper['kind'] === 'edit') {
                $row = $target->first();
                $target->update(['decision' => $row->decision === 'allowed' ? 'denied' : 'allowed']);
            } elseif ($tamper['kind'] === 'delete') {
                $target->delete();
            } else {
                throw new RuntimeException('Unknown tamper');
            }
        }
        $result['cases'][] = ['steps' => $steps, 'verify' => $ledger->verify($org->id)];
    }
} finally {
    DB::rollBack();
}
echo json_encode($result, JSON_THROW_ON_ERROR);
