<?php
declare(strict_types=1);

namespace App\Modules\Reliability\Contracts;

/** Internal service: callers must authorize the organization before invocation. */
interface ClaimReliability
{
    /** Null if the claim does not exist for this organization. */
    public function assess(int $organizationId, string $claimIdentity): ?array;
}
