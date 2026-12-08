<?php
declare(strict_types=1);

namespace App\Modules\Explanation\Contracts;

/** Internal service: callers must authorize the organization before invocation. */
interface ClaimExplanation
{
    /**
     * A single, traceable explanation of what the system currently concludes about a
     * claim and why: the conclusion, the basis it rests on (lifecycle, human
     * adjudication or evidence), the evidence identities behind each reason, and every
     * known limitation as an explicit caveat code. Read-only composition over the claim
     * graph, reliability assessment and adjudication record; nothing new is stored.
     * Null if the claim does not exist for this organization.
     */
    public function explain(int $organizationId, string $claimIdentity): ?array;
}
