<?php
declare(strict_types=1);

namespace App\Modules\Governance\Infrastructure;

use App\Modules\Governance\Contracts\AgentActionLedger;
use App\Modules\Governance\Domain\LedgerPolicy;
use App\Modules\Identity\Contracts\AgentRegistry;
use Illuminate\Support\Facades\DB;

final class DatabaseAgentActionLedger implements AgentActionLedger
{
    public function __construct(private AgentRegistry $agents)
    {
    }

    public function attempt(int $organizationId, string $agentIdentity, string $scope, string $action, ?string $subjectType = null, ?int $subjectId = null, ?int $onBehalfOfUserId = null): array
    {
        if (!preg_match('/\A[0-9a-f]{64}\z/', $agentIdentity)) {
            throw new \InvalidArgumentException('Invalid agent identity');
        }
        if (!LedgerPolicy::isValidLabel($scope) || !LedgerPolicy::isValidLabel($action)
            || ($subjectType !== null && !LedgerPolicy::isValidLabel($subjectType))
            || ($subjectId !== null && $subjectId < 1) || ($onBehalfOfUserId !== null && $onBehalfOfUserId < 1)) {
            throw new \InvalidArgumentException('Invalid ledger entry');
        }
        return DB::transaction(function () use ($organizationId, $agentIdentity, $scope, $action, $subjectType, $subjectId, $onBehalfOfUserId) {
            // Serializes appends per organization so the sequence stays gap-free and the chain linear.
            if (!DB::table('organizations')->where('id', $organizationId)->lockForUpdate()->exists()) {
                throw new \RuntimeException('Organization not found');
            }
            $agent = $this->agents->find($organizationId, $agentIdentity);
            $principalActive = $onBehalfOfUserId === null ? null : DB::table('users')->where('id', $onBehalfOfUserId)
                ->where('organization_id', $organizationId)->where('is_active', true)->exists();
            $decision = LedgerPolicy::decide($agent === null ? null : [
                'status' => $agent['status'], 'sponsor_active' => $agent['sponsor_active'], 'scopes' => $agent['scopes'],
            ], $scope, $principalActive);
            $last = DB::table('agent_action_ledger')->where('organization_id', $organizationId)
                ->orderByDesc('sequence')->first(['sequence', 'entry_hash']);
            $entry = [
                'organization_id' => $organizationId,
                'sequence' => $last ? (int) $last->sequence + 1 : 1,
                'agent_identity' => $agentIdentity, 'scope' => $scope, 'action' => $action,
                'subject_type' => $subjectType, 'subject_id' => $subjectId, 'on_behalf_of_user_id' => $onBehalfOfUserId,
                'decision' => $decision['decision'], 'reason' => $decision['reason'],
                'recorded_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
                'previous_hash' => $last ? (string) $last->entry_hash : LedgerPolicy::GENESIS_HASH,
            ];
            $entry['entry_hash'] = LedgerPolicy::entryHash($entry);
            DB::table('agent_action_ledger')->insert($entry);
            return $entry;
        });
    }

    public function forAgent(int $organizationId, string $agentIdentity, int $limit = 100): array
    {
        if ($limit < 1 || $limit > 500 || !preg_match('/\A[0-9a-f]{64}\z/', $agentIdentity)) {
            throw new \InvalidArgumentException('Invalid ledger query');
        }
        return DB::table('agent_action_ledger')->where('organization_id', $organizationId)
            ->where('agent_identity', $agentIdentity)->orderByDesc('sequence')->limit($limit)->get()
            ->map(fn ($row) => $this->hydrate($row))->all();
    }

    public function verify(int $organizationId): array
    {
        $rows = DB::table('agent_action_ledger')->where('organization_id', $organizationId)
            // Appends are serialized per organization, so id order is sequence order; verify()
            // still checks the sequence itself, so a renumbered row is caught.
            ->lazyById(500, 'id')->map(fn ($row) => $this->hydrate($row));
        return LedgerPolicy::verify($rows);
    }

    private function hydrate(object $row): array
    {
        return [
            'organization_id' => (int) $row->organization_id, 'sequence' => (int) $row->sequence,
            'agent_identity' => $row->agent_identity, 'scope' => $row->scope, 'action' => $row->action,
            'subject_type' => $row->subject_type, 'subject_id' => $row->subject_id === null ? null : (int) $row->subject_id,
            'on_behalf_of_user_id' => $row->on_behalf_of_user_id === null ? null : (int) $row->on_behalf_of_user_id,
            'decision' => $row->decision, 'reason' => $row->reason, 'recorded_at' => $row->recorded_at,
            'previous_hash' => $row->previous_hash, 'entry_hash' => $row->entry_hash,
        ];
    }
}
