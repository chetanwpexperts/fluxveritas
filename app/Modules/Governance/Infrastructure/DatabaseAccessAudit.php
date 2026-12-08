<?php
declare(strict_types=1);

namespace App\Modules\Governance\Infrastructure;

use App\Modules\Governance\Contracts\AccessAudit;
use App\Modules\Governance\Domain\AccessAuditPolicy;
use Illuminate\Support\Facades\DB;

final class DatabaseAccessAudit implements AccessAudit
{
    private const MAX_LIMIT = 500;

    public function record(
        int $organizationId,
        ?int $actorId,
        string $permission,
        string $decision,
        ?string $resourceType = null,
        ?string $resourceId = null,
        ?string $reason = null
    ): array {
        if (!AccessAuditPolicy::isValidPermission($permission)) {
            throw new \InvalidArgumentException('Invalid permission identifier');
        }
        if (!AccessAuditPolicy::isValidDecision($decision)) {
            throw new \InvalidArgumentException('Unsupported audit decision');
        }
        if (!AccessAuditPolicy::isValidReason($reason)) {
            throw new \InvalidArgumentException('Reason exceeds the maximum length');
        }
        $now = now()->utc();
        $occurredAt = $now->format('Y-m-d H:i:s');
        $digest = AccessAuditPolicy::digest($organizationId, $actorId, $permission, $decision, $resourceType, $resourceId, $reason, $occurredAt);
        $id = DB::table('access_audit_entries')->insertGetId([
            'organization_id' => $organizationId, 'actor_id' => $actorId, 'permission' => $permission,
            'decision' => $decision, 'resource_type' => $resourceType, 'resource_id' => $resourceId,
            'reason' => $reason, 'digest' => $digest, 'created_at' => $now,
        ]);
        return $this->hydrate(DB::table('access_audit_entries')->where('id', $id)->first());
    }

    public function recent(int $organizationId, int $limit, ?int $actorId = null, ?string $permission = null): array
    {
        $limit = max(1, min($limit, self::MAX_LIMIT));
        $query = DB::table('access_audit_entries')->where('organization_id', $organizationId);
        if ($actorId !== null) {
            $query->where('actor_id', $actorId);
        }
        if ($permission !== null) {
            $query->where('permission', $permission);
        }
        return $query->orderByDesc('id')->limit($limit)->get()->map(fn ($row) => $this->hydrate($row))->all();
    }

    private function hydrate(object $row): array
    {
        $occurredAt = $row->created_at instanceof \DateTimeInterface
            ? $row->created_at->format('Y-m-d H:i:s') : (string) $row->created_at;
        $expected = AccessAuditPolicy::digest(
            (int) $row->organization_id, $row->actor_id === null ? null : (int) $row->actor_id,
            $row->permission, $row->decision, $row->resource_type, $row->resource_id, $row->reason, $occurredAt,
        );
        return [
            'id' => (int) $row->id, 'organization_id' => (int) $row->organization_id,
            'actor_id' => $row->actor_id === null ? null : (int) $row->actor_id,
            'permission' => $row->permission, 'decision' => $row->decision,
            'resource_type' => $row->resource_type, 'resource_id' => $row->resource_id,
            'reason' => $row->reason, 'created_at' => $occurredAt,
            'integrity_verified' => hash_equals($expected, $row->digest),
        ];
    }
}
