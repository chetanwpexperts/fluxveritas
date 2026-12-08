<?php
declare(strict_types=1);

namespace App\Modules\Identity\Domain;

/** Pure rules for non-human actor identities: identity, vocabulary and lifecycle. */
final class AgentPolicy
{
    public const VERSION = 1;

    public const KINDS = ['ai_assistant', 'automation', 'mcp_client', 'integration'];

    /**
     * Closed scope vocabulary. Scopes describe what an agent may be allowed to ask for;
     * every call site must still perform its own tenant and permission checks.
     */
    public const SCOPES = [
        'evidence.read',
        'claims.read',
        'claims.write',
        'decisions.read',
        'goals.read',
        'reports.read',
        'automation.propose',
        'external.execute',
    ];

    public const STATUSES = ['active', 'suspended', 'revoked'];

    /** event => [allowed from-statuses, resulting status] */
    private const TRANSITIONS = [
        'suspend' => [['active'], 'suspended'],
        'reinstate' => [['suspended'], 'active'],
        'revoke' => [['active', 'suspended'], 'revoked'],
    ];

    public static function identity(int $organizationId, string $agentKey): string
    {
        if ($organizationId < 1 || !self::isValidKey($agentKey)) {
            throw new \InvalidArgumentException('Invalid agent identity');
        }
        return hash('sha256', 'agent:v1:'.$organizationId.':'.$agentKey);
    }

    public static function isValidKey(string $agentKey): bool
    {
        return preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/', $agentKey) === 1;
    }

    public static function isValidKind(string $kind): bool
    {
        return in_array($kind, self::KINDS, true);
    }

    /**
     * Distinct, sorted, all from the closed vocabulary, at least one.
     *
     * @param list<string> $scopes
     * @return list<string>
     */
    public static function normalizeScopes(array $scopes): array
    {
        $unique = [];
        foreach ($scopes as $scope) {
            if (!is_string($scope) || !in_array($scope, self::SCOPES, true)) {
                throw new \InvalidArgumentException('Unknown agent scope');
            }
            $unique[$scope] = true;
        }
        if ($unique === []) {
            throw new \InvalidArgumentException('An agent needs at least one scope');
        }
        $list = array_keys($unique);
        sort($list, SORT_STRING);
        return $list;
    }

    /** Resulting status, or null if the event is not allowed from this status. */
    public static function transition(string $status, string $event): ?string
    {
        if (!isset(self::TRANSITIONS[$event])) {
            throw new \InvalidArgumentException('Unknown agent lifecycle event');
        }
        [$from, $to] = self::TRANSITIONS[$event];
        return in_array($status, $from, true) ? $to : null;
    }

    public static function canChangeScopes(string $status): bool
    {
        return $status !== 'revoked';
    }

    /** Default deny: authority needs an active agent, an active sponsor, and the exact scope. */
    public static function permits(string $status, bool $sponsorActive, array $scopes, string $scope): bool
    {
        return $status === 'active' && $sponsorActive && in_array($scope, $scopes, true);
    }

    public static function normalizeReason(?string $reason, bool $required): ?string
    {
        $reason = $reason === null ? '' : trim($reason);
        if ($reason === '') {
            if ($required) {
                throw new \InvalidArgumentException('A reason is required');
            }
            return null;
        }
        if (mb_strlen($reason) > 1000) {
            throw new \InvalidArgumentException('Reason is too long');
        }
        return $reason;
    }
}
