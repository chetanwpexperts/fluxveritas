<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Governance\Contracts\AgentActionLedger;
use App\Modules\Identity\Contracts\AgentRegistry;
use App\Modules\Identity\Domain\AgentPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AgentActionLedgerTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $slug, ?int $organizationId = null): User
    {
        $organizationId ??= Organization::create(['name' => $slug, 'slug' => $slug])->id;
        $u = new User(['name' => $slug, 'email' => $slug.'@example.com', 'password' => 'secure-password-123']);
        $u->organization_id = $organizationId;
        $u->role = 'owner';
        $u->is_active = true;
        $u->save();
        return $u;
    }

    private function agent(User $u, array $scopes = ['claims.read']): string
    {
        return app(AgentRegistry::class)->register($u->organization_id, 'ops-bot', 'Ops', 'automation', $scopes, $u->id, $u->id)['identity'];
    }

    public function test_allowed_attempt_is_recorded_as_first_link(): void
    {
        $u = $this->user('a');
        $id = $this->agent($u);
        $entry = app(AgentActionLedger::class)->attempt($u->organization_id, $id, 'claims.read', 'claims.view', 'claim', 3, $u->id);
        self::assertSame('allowed', $entry['decision']);
        self::assertNull($entry['reason']);
        self::assertSame(1, $entry['sequence']);
        self::assertSame(str_repeat('0', 64), $entry['previous_hash']);
    }

    public function test_denials_are_recorded_with_reasons(): void
    {
        $u = $this->user('a');
        $ledger = app(AgentActionLedger::class);
        $registry = app(AgentRegistry::class);
        $id = $this->agent($u);
        self::assertSame('scope_not_granted', $ledger->attempt($u->organization_id, $id, 'claims.write', 'claims.revise')['reason']);
        $unknown = AgentPolicy::identity($u->organization_id, 'ghost');
        self::assertSame('unknown_agent', $ledger->attempt($u->organization_id, $unknown, 'claims.read', 'claims.view')['reason']);
        $registry->suspend($u->organization_id, $id, 'Paused.', $u->id);
        self::assertSame('agent_suspended', $ledger->attempt($u->organization_id, $id, 'claims.read', 'claims.view')['reason']);
        $registry->revoke($u->organization_id, $id, 'Retired.', $u->id);
        self::assertSame('agent_revoked', $ledger->attempt($u->organization_id, $id, 'claims.read', 'claims.view')['reason']);
        self::assertSame(['valid' => true, 'entries' => 4, 'first_invalid_sequence' => null], $ledger->verify($u->organization_id));
    }

    public function test_inactive_or_foreign_principal_is_denied(): void
    {
        $u = $this->user('a');
        $colleague = $this->user('colleague', $u->organization_id);
        $outsider = $this->user('b');
        $id = $this->agent($u);
        $ledger = app(AgentActionLedger::class);
        self::assertSame('principal_inactive', $ledger->attempt($u->organization_id, $id, 'claims.read', 'claims.view', null, null, $outsider->id)['reason']);
        $colleague->is_active = false;
        $colleague->save();
        self::assertSame('principal_inactive', $ledger->attempt($u->organization_id, $id, 'claims.read', 'claims.view', null, null, $colleague->id)['reason']);
    }

    public function test_tampering_is_detected(): void
    {
        $u = $this->user('a');
        $id = $this->agent($u);
        $ledger = app(AgentActionLedger::class);
        foreach (range(1, 3) as $i) {
            $ledger->attempt($u->organization_id, $id, 'claims.write', 'claims.revise', 'claim', $i);
        }
        DB::table('agent_action_ledger')->where('organization_id', $u->organization_id)->where('sequence', 2)
            ->update(['decision' => 'allowed', 'reason' => null]);
        self::assertSame(['valid' => false, 'entries' => 2, 'first_invalid_sequence' => 2], $ledger->verify($u->organization_id));
    }

    public function test_deleted_entry_is_detected(): void
    {
        $u = $this->user('a');
        $id = $this->agent($u);
        $ledger = app(AgentActionLedger::class);
        foreach (range(1, 3) as $i) {
            $ledger->attempt($u->organization_id, $id, 'claims.read', 'claims.view');
        }
        DB::table('agent_action_ledger')->where('organization_id', $u->organization_id)->where('sequence', 2)->delete();
        self::assertFalse($ledger->verify($u->organization_id)['valid']);
    }

    public function test_chains_are_per_organization_and_history_is_scoped(): void
    {
        $a = $this->user('a');
        $b = $this->user('b');
        $idA = $this->agent($a);
        $idB = $this->agent($b);
        $ledger = app(AgentActionLedger::class);
        $ledger->attempt($a->organization_id, $idA, 'claims.read', 'claims.view');
        $ledger->attempt($a->organization_id, $idA, 'claims.read', 'claims.view');
        $first = $ledger->attempt($b->organization_id, $idB, 'claims.read', 'claims.view');
        self::assertSame(1, $first['sequence']);
        // Using another organization's agent identity is just an unknown agent here.
        self::assertSame('unknown_agent', $ledger->attempt($b->organization_id, $idA, 'claims.read', 'claims.view')['reason']);
        self::assertCount(2, $ledger->forAgent($a->organization_id, $idA));
        self::assertSame([2, 1], array_column($ledger->forAgent($a->organization_id, $idA), 'sequence'));
        $seenByB = $ledger->forAgent($b->organization_id, $idA);
        self::assertCount(1, $seenByB);
        self::assertSame('unknown_agent', $seenByB[0]['reason']);
        self::assertTrue($ledger->verify($a->organization_id)['valid']);
        self::assertTrue($ledger->verify($b->organization_id)['valid']);
    }

    public function test_rejects_malformed_input(): void
    {
        $u = $this->user('a');
        $id = $this->agent($u);
        $this->expectException(\InvalidArgumentException::class);
        app(AgentActionLedger::class)->attempt($u->organization_id, $id, 'Claims Read', 'claims.view');
    }
}
