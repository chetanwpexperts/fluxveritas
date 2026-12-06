<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Architecture\DependencyGraph;
use Tests\Architecture\ModuleGuard;

final class ArchitectureGraphTest extends TestCase
{
    public function test_detects_disjoint_cycles_and_ignores_acyclic_branches(): void
    {
        self::assertSame([['A','B','C'],['D','E'],['F']], DependencyGraph::cycles([
            'A'=>['B'], 'B'=>['C','X'], 'C'=>['A'], 'D'=>['E'], 'E'=>['D'], 'F'=>['F'], 'X'=>['Y'],
        ]));
        self::assertSame([], DependencyGraph::cycles(['A'=>['B','C'],'B'=>['C']]));
    }

    public function test_module_cycles_are_detected_even_when_class_graph_is_acyclic(): void
    {
        $policy = ['legacy'=>[], 'modules'=>['AI','Evidence'], 'layers'=>['Application','Contracts']];
        $a='app/Modules/AI/Application/Analyze.php';
        $b='app/Modules/Evidence/Application/Read.php';
        $c='app/Modules/AI/Contracts/Gateway.php';
        $d='app/Modules/Evidence/Contracts/Reader.php';
        $result = ModuleGuard::graph([
            $a=>['App\Modules\Evidence\Contracts\Reader'],
            $b=>['App\Modules\AI\Contracts\Gateway','App\Missing'],
        ], [$a,$b,$c,$d], $policy);
        self::assertSame([], $result['class_cycles']);
        self::assertSame([['AI','Evidence']], $result['module_cycles']);
        self::assertSame([$b=>['App\Missing']], $result['unresolved_references']);
    }

    public function test_core_rejects_framework_helpers_and_dynamic_functions(): void
    {
        $source = <<<'PHP'
<?php
namespace App\Modules\AI\Domain;
use function app as container;
container('service');
\config('app.key');
$callback();
max(0, 1);
PHP;
        $errors = ModuleGuard::coreViolations($source);
        self::assertCount(3, $errors);
        self::assertStringContainsString('app', $errors[0]);
        self::assertStringContainsString('config', $errors[1]);
        self::assertStringContainsString('Dynamic', $errors[2]);
        self::assertSame([], ModuleGuard::coreViolations('<?php max(0, 1);'));
    }
}
