<?php
declare(strict_types=1);

namespace App\Modules\Explanation\Contracts;

/** Internal service: callers must authorize the organization before invocation. */
interface ClaimExplanation
{
    /**
     * A single structured, human-readable explanation of a claim's current
     * state: its statement, conclusion (evidence_state), confidence summary
     * (Truth-03's coverage/freshness/verification_state/historical_reliability),
     * the evidence itself (Truth-02), and any human adjudication of a
     * contradiction (Truth-04). Returns null if the claim does not exist for
     * this organization. Composes existing modules only - adds no new storage
     * and no new, invented metric.
     */
    public function explain(int $organizationId, string $claimIdentity): ?array;
}
