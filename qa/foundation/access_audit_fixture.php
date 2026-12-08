<?php
declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use App\Modules\Governance\Contracts\AccessAudit;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
$db = getenv('DB_DATABASE');
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('MAIL_MAILER') !== 'array'
    || !is_string($db) || !is_file($db) || basename($db) !== 'qa.sqlite'
    || !str_starts_with(basename(dirname($db)), 'outraq-qa-') || file_exists($root.'/.env')
    || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Disposable access audit fixture only');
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
    throw new RuntimeException('Access audit fixture case budget');
}
foreach ($cases as $case) {
    if (count($case['records']) > 10) {
        throw new RuntimeException('Access audit fixture record budget');
    }
}

$result = ['cases' => []];
DB::beginTransaction();
try {
    $audit = app(AccessAudit::class);
    foreach ($cases as $i => $case) {
        $org = Organization::create(['name' => 'QA Audit '.$i, 'slug' => 'qa-audit-'.$i]);
        $user = new User(['name' => 'qa', 'email' => 'qa-audit-'.$i.'@example.com', 'password' => 'secure-password-123']);
        $user->organization_id = $org->id;
        $user->role = 'owner';
        $user->is_active = true;
        $user->save();

        $ids = [];
        foreach ($case['records'] as $record) {
            try {
                $entry = $audit->record($org->id, $user->id, $record['permission'], $record['decision'], null, null, $record['reason'] ?? null);
                $ids[] = ['ok' => true, 'permission' => $entry['permission'], 'decision' => $entry['decision']];
            } catch (\InvalidArgumentException) {
                $ids[] = ['ok' => false];
            }
        }
        $recentCount = count($audit->recent($org->id, 500));
        $limited = $audit->recent($org->id, $case['limit']);
        $result['cases'][] = [
            'records' => $ids,
            'total_count' => $recentCount,
            'limited_count' => count($limited),
            'limited_decisions' => array_map(fn ($e) => $e['decision'], $limited),
        ];
    }
} finally {
    DB::rollBack();
}
echo json_encode($result, JSON_THROW_ON_ERROR);
