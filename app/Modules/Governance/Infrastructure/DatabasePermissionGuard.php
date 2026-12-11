<?php
declare(strict_types=1);

namespace App\Modules\Governance\Infrastructure;

use App\Models\User;
use App\Modules\Governance\Contracts\AccessAudit;
use App\Modules\Governance\Contracts\PermissionGuard;
use App\Portal\Permissions;

final class DatabasePermissionGuard implements PermissionGuard
{
    public function __construct(private AccessAudit $audit)
    {
    }

    public function check(
        int $organizationId,
        ?int $actorId,
        string $role,
        bool $isActive,
        string $permission,
        ?string $resourceType = null,
        ?string $resourceId = null
    ): bool {
        // A transient, never-persisted model: this reuses Permissions::allows()'s
        // real grant table exactly rather than re-deriving it here, so the two
        // never drift apart.
        $user = new User();
        $user->role = $role;
        $user->is_active = $isActive;
        $user->organization_id = $organizationId;
        $allowed = Permissions::allows($user, $permission);
        $this->audit->record($organizationId, $actorId, $permission, $allowed ? 'allowed' : 'denied', $resourceType, $resourceId);
        return $allowed;
    }
}
