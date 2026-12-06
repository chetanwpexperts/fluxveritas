<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Architecture\ModuleGuard;

final class ModuleBoundaryTest extends TestCase
{
    private function policy(): array
    {
        return json_decode(file_get_contents(dirname(__DIR__, 2).'/docs/architecture/module-policy.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_every_application_file_has_an_owner_and_respects_module_boundaries(): void
    {
        $result = ModuleGuard::scan(dirname(__DIR__, 2), $this->policy());
        self::assertNotEmpty($result['edges'], 'Dependency discovery must not silently return an empty graph');
        self::assertSame([], $result['errors'], implode("\n", $result['errors']));
    }

    public function test_guard_resolves_aliases_and_same_namespace_types(): void
    {
        $source = <<<'PHP'
<?php
namespace App\Modules\Evidence\Domain;
use Illuminate\Support\Facades\DB as Database;
final class Finding extends BaseFinding {
    public function run(LocalRule $rule): void {
        Database::table('x');
        app(\App\Modules\AI\Infrastructure\Provider::class);
    }
}
PHP;
        $refs = ModuleGuard::references($source);
        self::assertContains('Illuminate\Support\Facades\DB', $refs);
        self::assertContains('App\Modules\Evidence\Domain\BaseFinding', $refs);
        self::assertContains('App\Modules\Evidence\Domain\LocalRule', $refs);
        self::assertContains('App\Modules\AI\Infrastructure\Provider', $refs);
    }

    public function test_guard_rejects_forbidden_edges_and_accepts_explicit_contracts(): void
    {
        $domain = ['module', 'Evidence', 'Domain'];
        $application = ['module', 'Evidence', 'Application'];
        self::assertNotNull(ModuleGuard::violation($domain, 'Illuminate\Support\Facades\DB'));
        self::assertNotNull(ModuleGuard::violation($domain, 'App\Models\User'));
        self::assertNotNull(ModuleGuard::violation($domain, 'App\Modules\AI\Contracts\Gateway'));
        self::assertNotNull(ModuleGuard::violation($application, 'App\Modules\AI\Infrastructure\Gateway'));
        self::assertNotNull(ModuleGuard::violation($application, 'App\Modules\Evidence\Infrastructure\Repository'));
        self::assertNull(ModuleGuard::violation($application, 'App\Modules\AI\Contracts\Gateway'));
        self::assertNull(ModuleGuard::violation($domain, 'App\Modules\Evidence\Domain\Finding'));
        self::assertNotNull(ModuleGuard::violation(['legacy','Presentation','Legacy'], 'App\Modules\Evidence\Infrastructure\Repository'));
        self::assertNull(ModuleGuard::violation(['legacy','Presentation','Legacy'], 'App\Modules\Evidence\Contracts\ReadEvidence'));
    }

    public function test_unowned_files_and_unknown_layers_fail_closed(): void
    {
        $policy = $this->policy();
        self::assertNull(ModuleGuard::location('app/Portal/NewUnreviewedService.php', $policy));
        self::assertNull(ModuleGuard::location('app/Modules/Unknown/Domain/Item.php', $policy));
        self::assertNull(ModuleGuard::location('app/Modules/Evidence/Misc/Item.php', $policy));
        self::assertSame(['module','Evidence','Domain'], ModuleGuard::location('app/Modules/Evidence/Domain/Finding.php', $policy));
    }
}
