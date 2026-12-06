<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Simulation\Application\CompareScenarios;
use App\Modules\Simulation\Domain\GoalProjection;
use PHPUnit\Framework\TestCase;

final class SimulationDomainTest extends TestCase
{
    public function test_unknown_measurements_stay_unknown(): void
    {
        $projection = new GoalProjection();
        foreach (['at_most', 'at_least'] as $direction) {
            foreach ([-1000000, -1, 0, 1, 1000000] as $delta) {
                self::assertSame(['improvement'=>$delta,'projected'=>null,'gap'=>null,'clamped'=>false],
                    $projection->project(null,$direction,10,$delta));
            }
        }
    }

    public function test_projection_boundaries_and_monotonicity(): void
    {
        $projection = new GoalProjection();
        foreach (['at_most','at_least'] as $direction) {
            foreach ([0,1,10,1000000] as $observed) {
                foreach ([0,1,10,1000000] as $target) {
                    $previous = PHP_INT_MAX;
                    foreach ([-1000000,-11,-1,0,1,11,1000000] as $delta) {
                        $result = $projection->project($observed,$direction,$target,$delta);
                        self::assertGreaterThanOrEqual(0,$result['projected']);
                        self::assertGreaterThanOrEqual(0,$result['gap']);
                        self::assertLessThanOrEqual($previous,$result['gap']);
                        $previous = $result['gap'];
                        if ($delta === 0) {
                            self::assertSame($observed,$result['projected']);
                            self::assertFalse($result['clamped']);
                        }
                    }
                }
            }
        }
        self::assertSame(['improvement'=>5,'projected'=>0,'gap'=>0,'clamped'=>true],$projection->project(1,'at_most',0,5));
        self::assertSame(['improvement'=>-2,'projected'=>0,'gap'=>10,'clamped'=>true],$projection->project(0,'at_least',10,-2));
        self::assertSame(['improvement'=>2,'projected'=>3,'gap'=>7,'clamped'=>false],$projection->project(1,'at_least',10,2));
    }

    public function test_comparison_preserves_order_and_exact_minor_unit_arithmetic(): void
    {
        $input = [
            ['name'=>'Loss','low'=>'-2','expected'=>'0','high'=>'5','cost_minor'=>'1000000000','benefit_minor'=>'0','hours'=>'4'],
            ['name'=>'Gain','low'=>0,'expected'=>1,'high'=>2,'cost_minor'=>0,'benefit_minor'=>1000000000,'hours'=>0],
        ];
        $result = (new CompareScenarios(new GoalProjection()))->compare(1,'at_most',0,$input);
        self::assertSame(['Loss','Gain'],array_column($result,'name'));
        self::assertSame([-1000000000,1000000000],array_column($result,'net_minor'));
        self::assertSame(4,$result[0]['hours']);
        self::assertSame(['low','expected','high'],array_keys($result[0]['cases']));
        self::assertSame(3,$result[0]['cases']['low']['projected']);
        self::assertSame(0,$result[1]['cases']['expected']['projected']);
    }
}
