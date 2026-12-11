<?php
declare(strict_types=1);

namespace App\Modules\Governance\Contracts;

/** Internal service: callers must have already resolved the user's role/active state. */
interface PermissionGuard
{
    /**
     * Equivalent to calling App\Portal\Permissions::allows() directly, except
     * every decision - allowed or denied - is also recorded via AccessAudit.
     * $actorId is used only for the audit record; it has no effect on the
     * decision itself, which depends solely on $role, $isActive and
     * $permission, exactly as Permissions::allows() already defines it.
     */
    public function check(
        int $organizationId,
        ?int $actorId,
        string $role,
        bool $isActive,
        string $permission,
        ?string $resourceType = null,
        ?string $resourceId = null
    ): bool;
}
