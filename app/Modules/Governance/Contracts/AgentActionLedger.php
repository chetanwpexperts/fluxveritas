<?php
declare(strict_types=1);

namespace App\Modules\Governance\Contracts;

/**
 * Append-only, hash-chained record of every action an agent identity attempts,
 * with the authorization decision made at that moment. Internal service: callers
 * must authorize the organization before invocation, and must not perform the
 * action when the returned decision is 'denied'.
 */
interface AgentActionLedger
{
    /**
     * Decides (default deny, via the agent registry) and records the attempt in one
     * transaction. Denied attempts are recorded too, including ones by unknown agents.
     * action, scope and subject_type are lowercase labels; onBehalfOfUserId, when given,
     * must be an active member of the organization or the attempt is denied.
     */
    public function attempt(int $organizationId, string $agentIdentity, string $scope, string $action, ?string $subjectType = null, ?int $subjectId = null, ?int $onBehalfOfUserId = null): array;

    /** Most recent first, at most $limit (1-500) entries for one agent identity. */
    public function forAgent(int $organizationId, string $agentIdentity, int $limit = 100): array;

    /** Recomputes the organization's whole chain: ['valid', 'entries', 'first_invalid_sequence']. */
    public function verify(int $organizationId): array;
}
