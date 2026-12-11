<?php
declare(strict_types=1);

use App\Models\Organization;
use App\Modules\Governance\Contracts\PermissionGuard;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
$db = getenv('DB_DATABASE');
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('MAIL_MAILER') !== 'array'
    || !is_string($db) || !is_file($db) || basename($db) !== 'qa.sqlite'
    || !str_starts_with(basename(dirname($db)), 'outraq-qa-') || file_exists($root.'/.env')
    || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Disposable permission guard fixture only');
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $db) {
    throw new RuntimeException('Unexpected fixture environment');
}

$data = json_decode(stream_get_contents(STDIN, 262144), true, 512, JSON_THROW_ON_ERROR);
$cases = $data['cases'];
if (count($cases) > 500) {
    throw new RuntimeException('Permission guard fixture case budget');
}

$result = ['cases' => []];
DB::beginTransaction();
try {
    $org = Organization::create(['name' => 'QA Permission Guard', 'slug' => 'qa-permission-guard']);
    $guard = app(PermissionGuard::class);
    foreach ($cases as $case) {
        $decision = $guard->check($org->id, null, $case['role'], $case['is_active'], $case['permission']);
        $result['cases'][] = ['decision' => $decision];
    }
} finally {
    DB::rollBack();
}
echo json_encode($result, JSON_THROW_ON_ERROR);
