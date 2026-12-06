<?php
declare(strict_types=1);

namespace App\Modules\Simulation\Domain;

final class GoalProjection
{
    public function project(?int $observed, string $direction, int $target, int $delta): array
    {
        $raw = $observed === null ? null : $observed + ($direction === 'at_most' ? -$delta : $delta);
        $projected = $raw === null ? null : max(0, $raw);
        $gap = $projected === null ? null : ($direction === 'at_most'
            ? max(0, $projected - $target)
            : max(0, $target - $projected));

        return [
            'improvement' => $delta,
            'projected' => $projected,
            'gap' => $gap,
            'clamped' => $raw !== null && $raw < 0,
        ];
    }
}
