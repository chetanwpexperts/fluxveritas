<?php
declare(strict_types=1);

namespace App\Modules\Evidence\Contracts;

interface ObservationProvenance
{
    /** Internal trusted input only: caller must already authorize and scope the source query. */
    public function describe(int $organizationId, string $source, array $identity, string $label, string $detail, \DateTimeImmutable $observedAt): array;
}
