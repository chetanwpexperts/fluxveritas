<?php
declare(strict_types=1);

namespace App\Modules\Simulation\Application;

use App\Modules\Simulation\Contracts\ScenarioComparison;
use App\Modules\Simulation\Domain\GoalProjection;

final class CompareScenarios implements ScenarioComparison
{
    public function __construct(private readonly GoalProjection $projection) {}

    public function compare(?int $observed, string $direction, int $target, array $scenarios): array
    {
        $results = [];
        foreach ($scenarios as $scenario) {
            $cases = [];
            foreach (['low', 'expected', 'high'] as $case) {
                $cases[$case] = $this->projection->project($observed, $direction, $target, (int) $scenario[$case]);
            }
            $cost = (int) $scenario['cost_minor'];
            $benefit = (int) $scenario['benefit_minor'];
            $results[] = [
                'name' => $scenario['name'],
                'cases' => $cases,
                'cost_minor' => $cost,
                'benefit_minor' => $benefit,
                'net_minor' => $benefit - $cost,
                'hours' => (int) $scenario['hours'],
            ];
        }
        return $results;
    }
}
