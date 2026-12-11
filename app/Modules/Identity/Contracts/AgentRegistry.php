<?php
declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * Tenant-scoped registry of non-human actors (AI assistants, automations, MCP clients,
 * integrations). Internal service: callers must authorize the organization and the
 * acting user before invocation. An agent identity is not a credential.
 */
interface AgentRegistry
{
    /**
     * Registers a new agent. Fails (LogicException) if the key was ever used in this
     * organization, including by a revoked agent. The sponsor must be an active user of
     * the same organization.
     */
    public function register(int $organizationId, string $agentKey, string $displayName, string $kind, array $scopes, int $sponsorUserId, int $actorUserId): array;

    /** active -> suspended. Reason required. LogicException if not allowed from the current status. */
    public function suspend(int $organizationId, string $identity, string $reason, int $actorUserId): array;

    /** suspended -> active. Reason required. */
    public function reinstate(int $organizationId, string $identity, string $reason, int $actorUserId): array;

    /** active|suspended -> revoked. Terminal. Reason required. */
    public function revoke(int $organizationId, string $identity, string $reason, int $actorUserId): array;

    /** Replaces the granted scope set. Fails on a revoked agent. */
    public function changeScopes(int $organizationId, string $identity, array $scopes, ?string $reason, int $actorUserId): array;

    /** Hands accountability to another active member of the same organization. Fails on a revoked agent. Reason required. */
    public function changeSponsor(int $organizationId, string $identity, int $sponsorUserId, string $reason, int $actorUserId): array;

    public function find(int $organizationId, string $identity): ?array;

    /** The stable identity a key maps to in this organization (whether or not it is registered). */
    public function identityFor(int $organizationId, string $agentKey): string;

    /** All agents of the organization, oldest first, at most $limit (1-500). */
    public function all(int $organizationId, int $limit = 200): array;

    /** Append-only lifecycle history, oldest first. Empty for an unknown agent. */
    public function history(int $organizationId, string $identity): array;

    /**
     * Default-deny check: true only when the agent exists in this organization, is
     * active, its sponsor is still an active member of the organization, and the exact
     * scope is granted.
     */
    public function permits(int $organizationId, string $identity, string $scope): bool;
}
