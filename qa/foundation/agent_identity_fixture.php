<?php
declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use App\Modules\Identity\Contracts\AgentRegistry;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
$db = getenv('DB_DATABASE');
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('MAIL_MAILER') !== 'array'
    || !is_string($db) || !is_file($db) || basename($db) !== 'qa.sqlite'
    || !str_starts_with(basename(dirname($db)), 'outraq-qa-') || file_exists($root.'/.env')
    || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Disposable agent identity fixture only');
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
    throw new RuntimeException('Agent identity fixture case budget');
}
foreach ($cases as $case) {
    if (count($case['ops']) > 12) {
        throw new RuntimeException('Agent identity fixture op budget');
    }
}

$result = ['cases' => []];
DB::beginTransaction();
try {
    $registry = app(AgentRegistry::class);
    foreach ($cases as $i => $case) {
        $org = Organization::create(['name' => 'QA Agent '.$i, 'slug' => 'qa-agent-'.$i]);
        $people = [];
        foreach (['owner', 'sponsor', 'alternate'] as $who) {
            $user = new User(['name' => 'qa', 'email' => 'qa-agent-'.$who.'-'.$i.'@example.com', 'password' => 'secure-password-123']);
            $user->organization_id = $org->id;
            $user->role = $who === 'owner' ? 'owner' : 'member';
            $user->is_active = true;
            $user->save();
            $people[$who] = $user;
        }
        $register = fn () => $registry->register($org->id, 'qa-agent', 'QA agent', 'automation', $case['scopes'], $people['sponsor']->id, $people['owner']->id);
        $identity = $register()['identity'];
        $steps = [];
        foreach ($case['ops'] as $op) {
            try {
                switch ($op['op']) {
                    case 'suspend':
                        $registry->suspend($org->id, $identity, 'Synthetic reason.', $people['owner']->id);
                        break;
                    case 'reinstate':
                        $registry->reinstate($org->id, $identity, 'Synthetic reason.', $people['owner']->id);
                        break;
                    case 'revoke':
                        $registry->revoke($org->id, $identity, 'Synthetic reason.', $people['owner']->id);
                        break;
                    case 'scopes':
                        $registry->changeScopes($org->id, $identity, $op['scopes'], null, $people['owner']->id);
                        break;
                    case 'sponsor_off':
                    case 'sponsor_on':
                        $people['sponsor']->is_active = $op['op'] === 'sponsor_on';
                        $people['sponsor']->save();
                        break;
                    case 'responsor':
                        $registry->changeSponsor($org->id, $identity, $people['alternate']->id, 'Synthetic reason.', $people['owner']->id);
                        break;
                    case 'reregister':
                        $register();
                        break;
                    case 'check':
                        $steps[] = ['permits' => $registry->permits($org->id, $identity, $op['scope'])];
                        continue 2;
                    default:
                        throw new RuntimeException('Unknown op');
                }
                $steps[] = ['ok' => true];
            } catch (\LogicException) {
                $steps[] = ['ok' => false];
            }
        }
        $agent = $registry->find($org->id, $identity);
        $result['cases'][] = [
            'steps' => $steps,
            'status' => $agent['status'],
            'scopes' => $agent['scopes'],
            'events' => array_column($registry->history($org->id, $identity), 'event'),
        ];
    }
} finally {
    DB::rollBack();
}
echo json_encode($result, JSON_THROW_ON_ERROR);
