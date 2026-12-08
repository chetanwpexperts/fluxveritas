<?php
declare(strict_types=1);

namespace App\Modules\Adjudication\Contracts;

/** Internal service: callers must authorize the organization and the acting user before invocation. */
interface ContradictionAdjudication
{
    /**
     * Records a human resolution for a claim's current contradiction.
     * resolution must be one of: supported, contradicted, unresolved (see AdjudicationPolicy).
     * Fails if the claim does not exist, or its current evidence_state is not
     * 'contested' or 'contradicted' - there is nothing here for a human to adjudicate.
     * rationale is required (non-empty, bounded) so a resolution is never silent.
     */
    public function resolve(int $organizationId, string $claimIdentity, string $resolution, string $rationale, int $resolvedBy): array;

    /**
     * The adjudication that still applies to the claim's current version, or null if
     * none exists yet, or the claim has since been revised (superseding any prior one).
     */
    public function current(int $organizationId, string $claimIdentity): ?array;

    /** Full resolution history, oldest first, each entry marked whether it is superseded. */
    public function history(int $organizationId, string $claimIdentity): array;
}
