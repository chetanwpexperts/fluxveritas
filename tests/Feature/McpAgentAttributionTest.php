<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\FluxMcp\EndpointPolicy;
use App\FluxMcp\ExecutionService;
use App\Models\McpConnection;
use App\Models\McpRun;
use App\Models\Organization;
use App\Models\User;
use App\Modules\Governance\Contracts\AgentActionLedger;
use App\Modules\Identity\Contracts\AgentRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class McpAgentAttributionTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, ?int $organizationId = null, string $role = 'owner'): User
    {
        $organizationId ??= Organization::create(['name' => $email, 'slug' => $email])->id;
        $u = new User(['name' => $email, 'email' => $email, 'password' => 'secure-password-123']);
        $u->organization_id = $organizationId;
        $u->role = $role;
        $u->is_active = true;
        $u->save();
        return $u;
    }

    private function connection(User $owner): McpConnection
    {
        config(['fluxmcp.hosts' => ['mcp.example.com'], 'fluxmcp.execution_enabled' => true]);
        $this->partialMock(EndpointPolicy::class, fn ($mock) => $mock->shouldReceive('resolve')->andReturn('93.184.216.34'));
        Http::fake(['https://mcp.example.com/mcp' => Http::sequence()
            ->push(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['protocolVersion' => '2025-06-18', 'capabilities' => ['tools' => []]]], 200, ['Content-Type' => 'application/json'])
            ->push('', 202)
            ->push(['jsonrpc' => '2.0', 'id' => 2, 'result' => ['content' => [['type' => 'text', 'text' => 'result']]]], 200, ['Content-Type' => 'application/json'])]);
        return McpConnection::create([
            'organization_id' => $owner->organization_id, 'endpoint' => 'https://mcp.example.com/mcp', 'credential' => 'secret',
            'tools' => ['names' => ['list_tasks']], 'allowed_tools' => ['list_tasks'],
        ]);
    }

    public function test_request_assigns_agent_and_approval_is_recorded_in_ledger(): void
    {
        $owner = $this->user('a@example.com');
        $c = $this->connection($owner);
        $this->actingAs($owner)->post('/mcp/'.$c->id.'/request', ['tool' => 'list_tasks', 'arguments' => '{}'])->assertRedirect();
        $identity = app(AgentRegistry::class)->identityFor($owner->organization_id, ExecutionService::agentKey($c->id));
        self::assertSame($identity, $c->fresh()->agent_identity);
        $agent = app(AgentRegistry::class)->find($owner->organization_id, $identity);
        self::assertSame('mcp_client', $agent['kind']);
        self::assertSame(['external.execute'], $agent['scopes']);
        self::assertSame($owner->id, $agent['sponsor_user_id']);

        $run = McpRun::firstOrFail();
        $this->post('/mcp/runs/'.$run->id.'/decide', ['approve' => 1])->assertRedirect();
        $run->refresh();
        self::assertSame('succeeded', $run->status);
        self::assertSame(1, (int) $run->ledger_sequence);
        $entry = app(AgentActionLedger::class)->forAgent($owner->organization_id, $identity)[0];
        self::assertSame(['allowed', 'mcp.tool_call', 'mcp_run', $run->id, $owner->id],
            [$entry['decision'], $entry['action'], $entry['subject_type'], $entry['subject_id'], $entry['on_behalf_of_user_id']]);
        self::assertTrue(app(AgentActionLedger::class)->verify($owner->organization_id)['valid']);
    }

    public function test_suspended_agent_cancels_run_without_external_call(): void
    {
        $owner = $this->user('a@example.com');
        $c = $this->connection($owner);
        $this->actingAs($owner)->post('/mcp/'.$c->id.'/request', ['tool' => 'list_tasks', 'arguments' => '{}'])->assertRedirect();
        $identity = $c->fresh()->agent_identity;
        $this->post('/agents/'.$identity.'/suspend', ['reason' => 'Unexpected tool output.'])->assertRedirect();
        $run = McpRun::firstOrFail();
        $this->post('/mcp/runs/'.$run->id.'/decide', ['approve' => 1])->assertRedirect();
        self::assertSame('cancelled', $run->fresh()->status);
        Http::assertNothingSent();
        $entry = app(AgentActionLedger::class)->forAgent($owner->organization_id, $identity)[0];
        self::assertSame(['denied', 'agent_suspended'], [$entry['decision'], $entry['reason']]);
    }

    public function test_deactivated_sponsor_blocks_execution_until_sponsor_changes(): void
    {
        $owner = $this->user('a@example.com');
        $other = $this->user('b-owner@example.com', $owner->organization_id);
        $c = $this->connection($owner);
        $this->actingAs($owner)->post('/mcp/'.$c->id.'/request', ['tool' => 'list_tasks', 'arguments' => '{}'])->assertRedirect();
        $identity = $c->fresh()->agent_identity;
        $owner->is_active = false;
        $owner->save();
        $this->actingAs($other)->post('/mcp/runs/'.McpRun::firstOrFail()->id.'/decide', ['approve' => 1])->assertRedirect();
        self::assertSame('cancelled', McpRun::firstOrFail()->status);
        self::assertSame('sponsor_inactive', app(AgentActionLedger::class)->forAgent($other->organization_id, $identity)[0]['reason']);
        $this->post('/agents/'.$identity.'/sponsor', ['sponsor' => $other->id, 'reason' => 'Owner left.'])->assertRedirect();
        self::assertTrue(app(AgentRegistry::class)->permits($other->organization_id, $identity, 'external.execute'));
        Http::assertNothingSent();
    }

    public function test_agents_page_is_owner_only_and_tenant_scoped(): void
    {
        $owner = $this->user('a@example.com');
        $member = $this->user('m@example.com', $owner->organization_id, 'member');
        $stranger = $this->user('b@example.com');
        $identity = app(AgentRegistry::class)->register($owner->organization_id, 'ops-bot', 'Ops bot', 'automation', ['reports.read'], $owner->id, $owner->id)['identity'];
        $this->actingAs($owner)->get('/agents')->assertOk()->assertSee('Ops bot')->assertSee('verified');
        $this->actingAs($member)->get('/agents')->assertForbidden();
        $this->actingAs($stranger)->get('/agents')->assertOk()->assertDontSee('Ops bot');
        $this->post('/agents/'.$identity.'/suspend', ['reason' => 'Not mine.'])->assertNotFound();
        $this->actingAs($owner)->post('/agents/'.$identity.'/reinstate', ['reason' => 'Already active.'])->assertStatus(409);
        $this->post('/agents/'.$identity.'/suspend', ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post('/agents/'.$identity.'/sponsor', ['sponsor' => $stranger->id, 'reason' => 'Hand over.'])->assertStatus(422);
        $this->post('/agents/'.$identity.'/revoke', ['reason' => 'Retired.'])->assertRedirect();
        self::assertSame('revoked', app(AgentRegistry::class)->find($owner->organization_id, $identity)['status']);
        $this->post('/agents/'.$identity.'/delete', ['reason' => 'x'])->assertNotFound();
    }
}
