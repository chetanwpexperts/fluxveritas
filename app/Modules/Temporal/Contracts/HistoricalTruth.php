<?php
declare(strict_types=1);

namespace App\Modules\Temporal\Contracts;

/** Internal service: callers must authorize the organization before invocation. */
interface HistoricalTruth
{
    /**
     * Reconstructs what was knowable about a claim as of a past point in time,
     * using only the claim's revision history and the evidence links that
     * existed by then - never anything recorded afterward.
     *
     * Returns null if the claim does not exist for this organization. If the
     * claim did exist but $asOf predates its creation, the result has
     * 'existed' => false and no other historical fields; callers should not
     * treat a missing claim and a not-yet-opened claim as the same thing.
     */
    public function asOf(int $organizationId, string $claimIdentity, \DateTimeImmutable $asOf): ?array;
}
