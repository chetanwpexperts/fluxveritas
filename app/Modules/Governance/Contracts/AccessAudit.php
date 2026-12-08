<?php
declare(strict_types=1);

namespace App\Modules\Governance\Contracts;

/** Internal service: callers must authorize the organization before invocation. */
interface AccessAudit
{
    /**
     * Records a single authorization decision as a new, immutable row. decision
     * must be "allowed" or "denied". Every call is logged, even one identical in
     * every field to the previous call - this is an audit trail, not a dedup
     * store. $actorId may be null for a decision made before an actor could be
     * fully resolved (e.g. an expired session).
     */
    public function record(
        int $organizationId,
        ?int $actorId,
        string $permission,
        string $decision,
        ?string $resourceType = null,
        ?string $resourceId = null,
        ?string $reason = null
    ): array;

    /**
     * The most recent audit entries for an organization, newest first, capped at
     * $limit, optionally filtered by actor or permission. Each entry includes
     * 'integrity_verified' => bool: whether its stored digest still matches its
     * stored fields.
     */
    public function recent(int $organizationId, int $limit, ?int $actorId = null, ?string $permission = null): array;
}
