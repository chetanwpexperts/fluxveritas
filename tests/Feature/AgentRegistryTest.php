<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Identity\Contracts\AgentRegistry;
use App\Modules\Identity\Domain\AgentPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AgentRegistryTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $slug, ?int $organizationId = null): User
    {
        if ($organizationId === null) {
            $organizationId = Organization::create(['name' => $slug, 'slug' => $slug])->id;
        }
        $u = new User(['name' => $slug, 'email' => $slug.'@example.com', 'password' => 'secure-password-123']);
        $u->organization_id = $organizationId;
        $u->role = 'owner';
        $u->is_active = true;
        $u->save();
        return $u;
    }

    private function register(User $u, array $scopes = ['claims.read']): array
    {
        return app(AgentRegistry::class)->register($u->organization_id, 'sales-bot', 'Sales assistant', 'ai_assistant', $scopes, $u->id, $u->id);
    }

    public function test_register_creates_active_agent_with_history(): void
    {
        $u = $this->user('a');
        $agent = $this->register($u, ['evidence.read', 'claims.read']);
        self::assertSame(AgentPolicy::identity($u->organization_id, 'sales-bot'), $agent['identity']);
        self::assertSame('active', $agent['status']);
        self::assertSame(['claims.read', 'evidence.read'], $agent['scopes']);
        self::assertTrue($agent['sponsor_active']);
        $history = app(AgentRegistry::class)->history($u->organization_id, $agent['identity']);
        self::assertSame(['registered'], array_column($history, 'event'));
    }

    public function test_rejects_bad_kind_scope_and_foreign_sponsor(): void
    {
        $u = $this->user('a');
        $other = $this->user('b');
        $registry = app(AgentRegistry::class);
        $attempts = [
            fn () => $registry->register($u->organization_id, 'bot', 'Bot', 'robot', ['claims.read'], $u->id, $u->id),
            fn () => $registry->register($u->organization_id, 'bot', 'Bot', 'automation', ['root'], $u->id, $u->id),
            fn () => $registry->register($u->organization_id, 'bot', 'Bot', 'automation', ['claims.read'], $other->id, $u->id),
            fn () => $registry->register($u->organization_id, 'bot', ' ', 'automation', ['claims.read'], $u->id, $u->id),
        ];
        foreach ($attempts as $attempt) {
            try {
                $attempt();
                self::fail('Expected rejection');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_key_cannot_be_reused_even_after_revocation(): void
    {
        $u = $this->user('a');
        $agent = $this->register($u);
        app(AgentRegistry::class)->revoke($u->organization_id, $agent['identity'], 'Decommissioned.', $u->id);
        $this->expectException(\LogicException::class);
        $this->register($u);
    }

    public function test_lifecycle_and_permits(): void
    {
        $u = $this->user('a');
        $registry = app(AgentRegistry::class);
        $id = $this->register($u)['identity'];
        self::assertTrue($registry->permits($u->organization_id, $id, 'claims.read'));
        self::assertFalse($registry->permits($u->organization_id, $id, 'claims.write'));
        $registry->suspend($u->organization_id, $id, 'Investigating output.', $u->id);
        self::assertFalse($registry->permits($u->organization_id, $id, 'claims.read'));
        $registry->reinstate($u->organization_id, $id, 'Cleared.', $u->id);
        self::assertTrue($registry->permits($u->organization_id, $id, 'claims.read'));
        $registry->revoke($u->organization_id, $id, 'Retired.', $u->id);
        self::assertFalse($registry->permits($u->organization_id, $id, 'claims.read'));
        try {
            $registry->reinstate($u->organization_id, $id, 'Try again.', $u->id);
            self::fail('Revocation must be terminal');
        } catch (\LogicException) {
        }
        self::assertSame(['registered', 'suspended', 'reinstated', 'revoked'], array_column($registry->history($u->organization_id, $id), 'event'));
    }

    public function test_suspend_requires_a_reason(): void
    {
        $u = $this->user('a');
        $id = $this->register($u)['identity'];
        $this->expectException(\InvalidArgumentException::class);
        app(AgentRegistry::class)->suspend($u->organization_id, $id, '   ', $u->id);
    }

    public function test_scope_changes_apply_and_are_recorded_but_not_after_revocation(): void
    {
        $u = $this->user('a');
        $registry = app(AgentRegistry::class);
        $id = $this->register($u)['identity'];
        $agent = $registry->changeScopes($u->organization_id, $id, ['claims.write', 'claims.read'], null, $u->id);
        self::assertSame(['claims.read', 'claims.write'], $agent['scopes']);
        self::assertTrue($registry->permits($u->organization_id, $id, 'claims.write'));
        $history = $registry->history($u->organization_id, $id);
        self::assertSame(['claims.read'], $history[0]['scopes_after']);
        self::assertSame(['claims.read', 'claims.write'], $history[1]['scopes_after']);
        $registry->revoke($u->organization_id, $id, 'Retired.', $u->id);
        $this->expectException(\LogicException::class);
        $registry->changeScopes($u->organization_id, $id, ['claims.read'], null, $u->id);
    }

    public function test_deactivated_sponsor_removes_authority(): void
    {
        $owner = $this->user('a');
        $sponsor = $this->user('sponsor', $owner->organization_id);
        $registry = app(AgentRegistry::class);
        $id = $registry->register($owner->organization_id, 'ops-bot', 'Ops', 'automation', ['reports.read'], $sponsor->id, $owner->id)['identity'];
        self::assertTrue($registry->permits($owner->organization_id, $id, 'reports.read'));
        $sponsor->is_active = false;
        $sponsor->save();
        self::assertFalse($registry->permits($owner->organization_id, $id, 'reports.read'));
        self::assertFalse($registry->find($owner->organization_id, $id)['sponsor_active']);
        self::assertSame('active', $registry->find($owner->organization_id, $id)['status']);
    }

    public function test_tenant_isolation(): void
    {
        $a = $this->user('a');
        $b = $this->user('b');
        $id = $this->register($a)['identity'];
        $registry = app(AgentRegistry::class);
        self::assertNull($registry->find($b->organization_id, $id));
        self::assertSame([], $registry->history($b->organization_id, $id));
        self::assertFalse($registry->permits($b->organization_id, $id, 'claims.read'));
        $this->expectException(\RuntimeException::class);
        $registry->suspend($b->organization_id, $id, 'Not mine.', $b->id);
    }
}
