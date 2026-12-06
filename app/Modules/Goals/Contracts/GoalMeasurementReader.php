<?php
declare(strict_types=1);

namespace App\Modules\Goals\Contracts;

/** Internal read port. Caller must authorize the organization before invoking. */
interface GoalMeasurementReader
{
    /** @return array{observed_value: ?int, coverage: string} */
    public function measure(int $organizationId, string $metric, \DateTimeImmutable $now): array;
}
