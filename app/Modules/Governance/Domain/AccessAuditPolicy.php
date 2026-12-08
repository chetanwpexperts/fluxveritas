<?php
declare(strict_types=1);

namespace App\Modules\Governance\Domain;

final class AccessAuditPolicy
{
    public const DECISIONS = ['allowed', 'denied'];
    public const MAX_REASON_LENGTH = 1000;
    private const PERMISSION_PATTERN = '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)*$/';

    public static function isValidDecision(string $decision): bool
    {
        return in_array($decision, self::DECISIONS, true);
    }

    public static function isValidPermission(string $permission): bool
    {
        return $permission !== '' && strlen($permission) <= 64 && preg_match(self::PERMISSION_PATTERN, $permission) === 1;
    }

    public static function isValidReason(?string $reason): bool
    {
        return $reason === null || mb_strlen($reason) <= self::MAX_REASON_LENGTH;
    }

    /**
     * A tamper-evidence digest over the entry's own fields - not a cryptographic
     * signature, not an identity/dedup key. Every decision is logged as its own
     * row, even one identical in every field to the row before it; this digest
     * only lets a reader detect whether a stored row's fields were altered
     * after the fact.
     */
    public static function digest(
        int $organizationId,
        ?int $actorId,
        string $permission,
        string $decision,
        ?string $resourceType,
        ?string $resourceId,
        ?string $reason,
        string $occurredAt
    ): string {
        return hash('sha256', implode('|', [
            $organizationId, $actorId ?? '', $permission, $decision,
            $resourceType ?? '', $resourceId ?? '', $reason ?? '', $occurredAt,
        ]));
    }
}
