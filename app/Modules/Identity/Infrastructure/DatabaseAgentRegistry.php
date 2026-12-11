<?php
declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Contracts\AgentRegistry;
use App\Modules\Identity\Domain\AgentPolicy;
use Illuminate\Support\Facades\DB;

final class DatabaseAgentRegistry implements AgentRegistry
{
    public function register(int $organizationId, string $agentKey, string $displayName, string $kind, array $scopes, int $sponsorUserId, int $actorUserId): array
    {
        $identity = AgentPolicy::identity($organizationId, $agentKey);
        if (!AgentPolicy::isValidKind($kind)) {
            throw new \InvalidArgumentException('Unknown agent kind');
        }
        $displayName = trim($displayName);
        if ($displayName === '' || mb_strlen($displayName) > 120) {
            throw new \InvalidArgumentException('Invalid agent display name');
        }
        $scopes = AgentPolicy::normalizeScopes($scopes);
        return DB::transaction(function () use ($organizationId, $agentKey, $identity, $displayName, $kind, $scopes, $sponsorUserId, $actorUserId) {
            DB::table('organizations')->where('id', $organizationId)->lockForUpdate()->first();
            if (!$this->sponsorActive($organizationId, $sponsorUserId)) {
                throw new \InvalidArgumentException('Sponsor must be an active member of the organization');
            }
            if (DB::table('agent_identities')->where('organization_id', $organizationId)->where('agent_key', $agentKey)->exists()) {
                throw new \LogicException('Agent key already used in this organization');
            }
            $now = now()->utc();
            $id = DB::table('agent_identities')->insertGetId([
                'organization_id' => $organizationId, 'identity' => $identity, 'identity_version' => AgentPolicy::VERSION,
                'agent_key' => $agentKey, 'display_name' => $displayName, 'kind' => $kind,
                'sponsor_user_id' => $sponsorUserId, 'status' => 'active',
                'scopes' => json_encode($scopes, JSON_THROW_ON_ERROR), 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->record($id, $organizationId, 'registered', 'active', $scopes, null, $actorUserId);
            return $this->find($organizationId, $identity);
        });
    }

    public function suspend(int $organizationId, string $identity, string $reason, int $actorUserId): array
    {
        return $this->transition($organizationId, $identity, 'suspend', 'suspended', $reason, $actorUserId);
    }

    public function reinstate(int $organizationId, string $identity, string $reason, int $actorUserId): array
    {
        return $this->transition($organizationId, $identity, 'reinstate', 'reinstated', $reason, $actorUserId);
    }

    public function revoke(int $organizationId, string $identity, string $reason, int $actorUserId): array
    {
        return $this->transition($organizationId, $identity, 'revoke', 'revoked', $reason, $actorUserId);
    }

    public function changeScopes(int $organizationId, string $identity, array $scopes, ?string $reason, int $actorUserId): array
    {
        $scopes = AgentPolicy::normalizeScopes($scopes);
        $reason = AgentPolicy::normalizeReason($reason, false);
        return DB::transaction(function () use ($organizationId, $identity, $scopes, $reason, $actorUserId) {
            $row = $this->lockedRow($organizationId, $identity);
            if (!AgentPolicy::canChangeScopes($row->status)) {
                throw new \LogicException('Cannot change scopes of a revoked agent');
            }
            DB::table('agent_identities')->where('id', $row->id)->update([
                'scopes' => json_encode($scopes, JSON_THROW_ON_ERROR), 'updated_at' => now()->utc(),
            ]);
            $this->record((int) $row->id, $organizationId, 'scopes_changed', $row->status, $scopes, $reason, $actorUserId);
            return $this->find($organizationId, $identity);
        });
    }

    public function changeSponsor(int $organizationId, string $identity, int $sponsorUserId, string $reason, int $actorUserId): array
    {
        $reason = AgentPolicy::normalizeReason($reason, true);
        return DB::transaction(function () use ($organizationId, $identity, $sponsorUserId, $reason, $actorUserId) {
            $row = $this->lockedRow($organizationId, $identity);
            if ($row->status === 'revoked') {
                throw new \LogicException('Cannot change the sponsor of a revoked agent');
            }
            if (!$this->sponsorActive($organizationId, $sponsorUserId)) {
                throw new \InvalidArgumentException('Sponsor must be an active member of the organization');
            }
            DB::table('agent_identities')->where('id', $row->id)->update(['sponsor_user_id' => $sponsorUserId, 'updated_at' => now()->utc()]);
            $this->record((int) $row->id, $organizationId, 'sponsor_changed', $row->status, $this->scopes($row->scopes), $reason, $actorUserId);
            return $this->find($organizationId, $identity);
        });
    }

    public function identityFor(int $organizationId, string $agentKey): string
    {
        return AgentPolicy::identity($organizationId, $agentKey);
    }

    public function all(int $organizationId, int $limit = 200): array
    {
        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('Invalid agent list limit');
        }
        return DB::table('agent_identities')->where('organization_id', $organizationId)->orderBy('id')->limit($limit)
            ->pluck('identity')->map(fn ($identity) => $this->find($organizationId, $identity))->all();
    }

    public function find(int $organizationId, string $identity): ?array
    {
        $row = $this->row($organizationId, $identity);
        if (!$row) {
            return null;
        }
        return [
            'identity' => $row->identity, 'identity_version' => (int) $row->identity_version,
            'agent_key' => $row->agent_key, 'display_name' => $row->display_name, 'kind' => $row->kind,
            'sponsor_user_id' => $row->sponsor_user_id === null ? null : (int) $row->sponsor_user_id,
            'sponsor_active' => $row->sponsor_user_id !== null && $this->sponsorActive($organizationId, (int) $row->sponsor_user_id),
            'status' => $row->status, 'scopes' => $this->scopes($row->scopes),
            'created_at' => (string) $row->created_at, 'updated_at' => (string) $row->updated_at,
        ];
    }

    public function history(int $organizationId, string $identity): array
    {
        $row = $this->row($organizationId, $identity);
        if (!$row) {
            return [];
        }
        return DB::table('agent_identity_events')->where('organization_id', $organizationId)
            ->where('agent_identity_id', $row->id)->orderBy('id')->get()
            ->map(fn ($e) => [
                'event' => $e->event, 'status_after' => $e->status_after, 'scopes_after' => $this->scopes($e->scopes_after),
                'reason' => $e->reason, 'actor_user_id' => $e->actor_user_id === null ? null : (int) $e->actor_user_id,
                'occurred_at' => (string) $e->occurred_at,
            ])->all();
    }

    public function permits(int $organizationId, string $identity, string $scope): bool
    {
        $row = $this->row($organizationId, $identity);
        if (!$row || $row->sponsor_user_id === null) {
            return false;
        }
        return AgentPolicy::permits($row->status, $this->sponsorActive($organizationId, (int) $row->sponsor_user_id), $this->scopes($row->scopes), $scope);
    }

    private function transition(int $organizationId, string $identity, string $event, string $recorded, string $reason, int $actorUserId): array
    {
        $reason = AgentPolicy::normalizeReason($reason, true);
        return DB::transaction(function () use ($organizationId, $identity, $event, $recorded, $reason, $actorUserId) {
            $row = $this->lockedRow($organizationId, $identity);
            $next = AgentPolicy::transition($row->status, $event);
            if ($next === null) {
                throw new \LogicException('Agent lifecycle transition not allowed from '.$row->status);
            }
            DB::table('agent_identities')->where('id', $row->id)->update(['status' => $next, 'updated_at' => now()->utc()]);
            $this->record((int) $row->id, $organizationId, $recorded, $next, $this->scopes($row->scopes), $reason, $actorUserId);
            return $this->find($organizationId, $identity);
        });
    }

    private function record(int $agentId, int $organizationId, string $event, string $statusAfter, array $scopes, ?string $reason, int $actorUserId): void
    {
        DB::table('agent_identity_events')->insert([
            'agent_identity_id' => $agentId, 'organization_id' => $organizationId, 'event' => $event,
            'status_after' => $statusAfter, 'scopes_after' => json_encode($scopes, JSON_THROW_ON_ERROR),
            'reason' => $reason, 'actor_user_id' => $actorUserId, 'occurred_at' => now()->utc(),
        ]);
    }

    private function sponsorActive(int $organizationId, int $userId): bool
    {
        return DB::table('users')->where('id', $userId)->where('organization_id', $organizationId)->where('is_active', true)->exists();
    }

    private function row(int $organizationId, string $identity): ?object
    {
        if (!preg_match('/\A[0-9a-f]{64}\z/', $identity)) {
            throw new \InvalidArgumentException('Invalid agent identity lookup');
        }
        return DB::table('agent_identities')->where('organization_id', $organizationId)->where('identity', $identity)->first();
    }

    private function lockedRow(int $organizationId, string $identity): object
    {
        if (!preg_match('/\A[0-9a-f]{64}\z/', $identity)) {
            throw new \InvalidArgumentException('Invalid agent identity lookup');
        }
        $row = DB::table('agent_identities')->where('organization_id', $organizationId)->where('identity', $identity)->lockForUpdate()->first();
        if (!$row) {
            throw new \RuntimeException('Agent not found');
        }
        return $row;
    }

    /** @return list<string> */
    private function scopes(string $json): array
    {
        $decoded = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        return is_array($decoded) ? array_values($decoded) : [];
    }
}
