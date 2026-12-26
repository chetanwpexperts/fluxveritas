<?php
namespace Tests\Feature;

use App\FluxIntelligence\RuleEngine;
use App\FluxMcp\EndpointPolicy;
use App\Models\BusinessRule;
use App\Models\McpConnection;
use App\Models\McpRun;
use App\Models\Organization;
use App\Models\User;
use App\Models\WorkflowRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmartApprovalsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(string $email): User
    {
        $org = Organization::create(['name' => $email, 'slug' => $email]);
        $u = new User(['name' => 'Owner '.$email, 'email' => $email, 'password' => 'secure-password-123']);
        $u->organization_id = $org->id; $u->role = 'owner'; $u->is_active = true; $u->save();
        return $u;
    }

    private function fakeMcp(): void
    {
        config(['fluxmcp.hosts' => ['mcp.example.com'], 'fluxmcp.execution_enabled' => true]);
        $this->partialMock(EndpointPolicy::class, fn ($mock) => $mock->shouldReceive('resolve')->andReturn('93.184.216.34'));
        Http::fake(function (Request $request) {
            return match ($request['method']) {
                'initialize' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['protocolVersion' => '2025-06-18', 'capabilities' => ['tools' => []]]], 200, ['Content-Type' => 'application/json']),
                'notifications/initialized' => Http::response('', 202),
                default => Http::response(['jsonrpc' => '2.0', 'id' => 2, 'result' => ['content' => [['type' => 'text', 'text' => 'ok']]]], 200, ['Content-Type' => 'application/json']),
            };
        });
    }

    private function connection(User $owner): McpConnection
    {
        return McpConnection::create(['organization_id' => $owner->organization_id, 'endpoint' => 'https://mcp.example.com/mcp', 'credential' => 'secret',
            'tools' => ['names' => ['list_tasks', 'refund.payment', 'get_time']]]);
    }

    public function test_risk_levels_are_saved_by_position_and_validated(): void
    {
        $this->fakeMcp();
        $owner = $this->owner('risk@example.com');
        $c = $this->connection($owner);
        $this->actingAs($owner)->post('/mcp/'.$c->id.'/permissions', ['tools' => ['list_tasks'], 'risk' => [0 => 'extreme']])->assertSessionHasErrors('risk.0');
        $this->post('/mcp/'.$c->id.'/permissions', ['tools' => ['list_tasks'], 'risk' => [7 => 'high']])->assertUnprocessable();
        $this->post('/mcp/'.$c->id.'/permissions', ['tools' => ['list_tasks', 'refund.payment', 'get_time'], 'risk' => [0 => 'medium', 1 => 'high', 2 => 'low'], 'auto_run_low' => 1])->assertRedirect();
        $c->refresh();
        // MySQL normalises JSON key order, so compare without relying on it.
        $risks = $c->tool_risks;
        ksort($risks);
        $this->assertSame(['get_time' => 'low', 'refund.payment' => 'high'], $risks);
        $this->assertTrue($c->auto_run_low);
        $this->get('/mcp/execution')->assertOk()->assertSee('High risk')->assertSee('Low risk');
        Http::assertNothingSent();
    }

    public function test_high_risk_needs_acknowledgement_and_card_is_plain_language(): void
    {
        $this->fakeMcp();
        $owner = $this->owner('high@example.com');
        $c = $this->connection($owner);
        $this->actingAs($owner)->post('/mcp/'.$c->id.'/permissions', ['tools' => ['refund.payment'], 'risk' => [1 => 'high']])->assertRedirect();
        $this->post('/mcp/'.$c->id.'/request', ['tool' => 'refund.payment', 'arguments' => '{"amount":5000,"customer":"Acme Corp"}'])->assertRedirect();
        $run = McpRun::firstOrFail();
        $this->assertSame('high', $run->risk);
        $this->get('/mcp/execution')->assertOk()->assertSee('Run the tool “refund.payment” on mcp.example.com', false)
            ->assertSee('amount: 5000')->assertSee('customer: Acme Corp')->assertSee('I have read this high-risk request');
        $this->post('/mcp/runs/'.$run->id.'/decide', ['approve' => 1])->assertUnprocessable();
        $this->assertSame('awaiting_approval', $run->fresh()->status);
        Http::assertNothingSent();
        $this->post('/mcp/runs/'.$run->id.'/decide', ['approve' => 1, 'acknowledge' => 1])->assertRedirect();
        $run->refresh();
        $this->assertSame('succeeded', $run->status);
        $this->assertFalse($run->auto_approved);
        $this->assertSame($owner->id, $run->approved_by);
    }

    public function test_low_risk_runs_without_second_click_only_when_enabled(): void
    {
        $this->fakeMcp();
        $owner = $this->owner('low@example.com');
        $c = $this->connection($owner);
        $this->actingAs($owner)->post('/mcp/'.$c->id.'/permissions', ['tools' => ['get_time', 'list_tasks'], 'risk' => [2 => 'low']])->assertRedirect();
        $this->post('/mcp/'.$c->id.'/request', ['tool' => 'get_time', 'arguments' => '{}'])->assertRedirect();
        $this->assertSame('awaiting_approval', McpRun::firstOrFail()->status);
        Http::assertNothingSent();

        $this->post('/mcp/'.$c->id.'/permissions', ['tools' => ['get_time', 'list_tasks'], 'risk' => [2 => 'low'], 'auto_run_low' => 1])->assertRedirect();
        $this->assertSame('cancelled', McpRun::firstOrFail()->status);
        $this->post('/mcp/'.$c->id.'/request', ['tool' => 'get_time', 'arguments' => '{}'])->assertRedirect()->assertSessionHas('status');
        $auto = McpRun::orderByDesc('id')->firstOrFail();
        $this->assertSame('succeeded', $auto->status);
        $this->assertTrue($auto->auto_approved);
        $this->assertSame($owner->id, $auto->approved_by);
        $this->assertNotNull($auto->ledger_sequence);

        // Medium tools still wait for approval even with the low-risk policy on.
        $this->post('/mcp/'.$c->id.'/request', ['tool' => 'list_tasks', 'arguments' => '{}'])->assertRedirect();
        $this->assertSame('awaiting_approval', McpRun::orderByDesc('id')->firstOrFail()->status);

        // Pause still stops the low-risk path.
        $this->post('/control/pause', ['reason' => 'Check', 'confirm' => 1]);
        $this->post('/mcp/'.$c->id.'/request', ['tool' => 'get_time', 'arguments' => '{}'])->assertStatus(423);
        $this->assertSame(3, McpRun::count());
    }

    public function test_fast_manual_approvals_show_a_fatigue_warning_and_cards_explain_why(): void
    {
        $owner = $this->owner('pace@example.com');
        $this->actingAs($owner)->post('/rules', ['name' => 'Quiet day', 'condition' => 'event_below', 'window_hours' => 24, 'threshold' => 1])->assertRedirect();
        $rule = BusinessRule::firstOrFail();
        $this->post('/workflows', ['business_rule_id' => $rule->id, 'name' => 'Check quiet day', 'action' => 'create_review_item', 'requires_approval' => 1])->assertRedirect();
        app(RuleEngine::class)->evaluate($owner->organization_id, $rule->id);
        $this->get('/workflows')->assertOk()->assertSee('Why: rule “Quiet day” saw 0 events in 24h', false)->assertDontSee('Slow down');

        $run = WorkflowRun::firstOrFail();
        DB::table('workflow_runs')->where('id', $run->id)->update(['status' => 'rejected']);
        $workflowId = $run->workflow_id;
        for ($i = 0; $i < 10; $i++) {
            $alert = DB::table('business_alerts')->insertGetId(['business_rule_id' => $rule->id, 'observed_count' => 0, 'window_start' => now()->subDay(), 'window_end' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('workflow_runs')->insert(['workflow_id' => $workflowId, 'business_alert_id' => $alert, 'status' => 'succeeded', 'approved_by' => $owner->id, 'approved_at' => now()->subMinutes(2), 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->get('/workflows')->assertOk()->assertSee('You approved 10 requests in the last 10 minutes');
        $other = $this->owner('calm@example.com');
        $this->actingAs($other)->get('/workflows')->assertOk()->assertDontSee('Slow down');
        DB::table('workflow_runs')->where('approved_by', $owner->id)->update(['approved_at' => now()->subMinutes(30)]);
        $this->actingAs($owner)->get('/workflows')->assertOk()->assertDontSee('Slow down');
    }
}
