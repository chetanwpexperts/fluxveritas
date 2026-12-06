<?php
declare(strict_types=1);

namespace App\Modules\Simulation\Contracts;

interface ScenarioComparison
{
    /** Compare explicit assumptions, not forecasts. Null means no observed baseline. */
    public function compare(?int $observed, string $direction, int $target, array $scenarios): array;
}
