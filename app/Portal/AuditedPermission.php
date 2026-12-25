<?php
declare(strict_types=1);

namespace App\Portal;

use App\Models\User;
use App\Modules\Governance\Contracts\PermissionGuard;

/**
 * Enforcement-point permission check: aborts with 403 unless allowed, and
 * records every decision (allowed or denied) in the access audit via B3's
 * PermissionGuard. Use this only where access is actually enforced; checks
 * that merely decide what to display (nav links, dashboard tiles) should keep
 * calling Permissions::allows() so page views don't flood the audit log.
 */
final class AuditedPermission
{
    public function __construct(private PermissionGuard $guard)
    {
    }

    public function enforce(?User $user, string $permission, ?string $resourceType = null, ?string $resourceId = null): void
    {
        // No organization means there is no tenant to scope an audit row to;
        // Permissions::allows() would deny this user anyway.
        if (!$user || !$user->organization_id) {
            abort(403);
        }
        $allowed = $this->guard->check(
            (int) $user->organization_id,
            (int) $user->id,
            (string) $user->role,
            (bool) $user->is_active,
            $permission,
            $resourceType,
            $resourceId,
        );
        abort_unless($allowed, 403);
    }
}
