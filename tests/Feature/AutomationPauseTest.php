<?php
namespace Tests\Feature;

use App\FluxAutomation\WorkflowEngine;
use App\FluxIntelligence\RuleEngine;
use App\FluxMcp\EndpointPolicy;
use App\Models\BusinessRule;
use App\Models\IntegrationConnection;
use App\Models\McpConnection;
use App\Models\McpRun;
use App\Models\Organization;
use App\Models\User;
use App\Models\WorkflowRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AutomationPauseTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'owner', ?int $org = null): User
    {
        $org ??= Organization::create(['name' => $email, 'slug' => $email])->id;
        $u = new User(['name' => 'User '.$email, 'email' => $email, 'password' => 'secure-password-123']);
        $u->organization_id = $org; $u->role = $role; $u->is_active = true; $u->save();
        return $u;
    }

    public function test_only_owners_pause_and_resume_and_history_is_recorded(): void
    {
        $owner = $this->user('owner@example.com');
        $member = $this->user('member@example.com', 'member', $owner->organization_id);
        $other = $this->user('other@example.com');

        $this->actingAs($member)->get('/control')->assertForbidden();
        $this->post('/control/pause', ['reason' => 'x', 'confirm' => 1])->assertForbidden();

        $this->actingAs($owner)->get('/control')->assertOk()->assertSee('Running.');
        $this->post('/control/pause', ['reason' => 'Unexpected refunds'])->assertSessionHasErrors('confirm');
        $this->post('/control/pause', ['confirm' => 1])->assertSessionHasErrors('reason');
        $this->post('/control/pause', ['reason' => str_repeat('a', 201), 'confirm' => 1])->assertSessionHasErrors('reason');
        $this->post('/control/pause', ['reason' => 'Unexpected refunds', 'confirm' => 1])->assertRedirect('/control');
        $this->post('/control/pause', ['reason' => 'Again', 'confirm' => 1])->assertRedirect('/control');
        $this->assertDatabaseCount('automation_pause_events', 1);

        $this->get('/dashboard')->assertOk()->assertSee('All AI and automation are paused')->assertSee('Unexpected refunds')->assertSee('Review and resume');
        $this->actingAs($member)->get('/dashboard')->assertOk()->assertSee('All AI and automation are paused')->assertDontSee('Review and resume');
        $this->actingAs($other)->get('/dashboard')->assertOk()->assertDontSee('All AI and automation are paused');
        $this->post('/control/resume', ['confirm' => 1])->assertRedirect('/control');
        $this->actingAs($owner)->get('/dashboard')->assertSee('All AI and automation are paused');

        $this->actingAs($member)->post('/control/resume', ['confirm' => 1])->assertForbidden();
        $this->actingAs($owner)->post('/control/resume', [])->assertSessionHasErrors('confirm');
        $this->post('/control/resume', ['confirm' => 1])->assertRedirect('/control');
        $this->get('/dashboard')->assertDontSee('All AI and automation are paused');
        $this->get('/control')->assertOk()->assertSee('Paused')->assertSee('Resumed')->assertSee('Unexpected refunds');
        $this->assertSame(['pause', 'resume'], DB::table('automation_pause_events')->orderBy('id')->pluck('action')->all());
        $this->assertNull(DB::table('organizations')->where('id', $owner->organization_id)->value('automation_paused_at'));
    }

    public function test_paused_workspace_blocks_mcp_requests_and_approvals_but_allows_rejection(): void
    {
        config(['fluxmcp.hosts' => ['mcp.example.com'], 'fluxmcp.execution_enabled' => true]);
        $this->partialMock(EndpointPolicy::class, fn ($mock) => $mock->shouldReceive('resolve')->andReturn('93.184.216.34'));
        Http::fake();
        $owner = $this->user('a@example.com');
        $c = McpConnection::create(['organization_id' => $owner->organization_id, 'endpoint' => 'https://mcp.example.com/mcp', 'credential' => 'secret', 'tools' => ['names' => ['list_tasks']]]);
        $this->actingAs($owner)->post('/mcp/'.$c->id.'/permissions', ['tools' => ['list_tasks']])->assertRedirect();
        $this->post('/mcp/'.$c->id.'/request', ['tool' => 'list_tasks', 'arguments' => '{}'])->assertRedirect();
        $this->post('/mcp/'.$c->id.'/request', ['tool' => 'list_tasks', 'arguments' => '{}'])->assertRedirect();
        [$first, $second] = McpRun::orderBy('id')->get()->all();

        $this->post('/control/pause', ['reason' => 'Investigating', 'confirm' => 1]);
        $this->post('/mcp/'.$c->id.'/request', ['tool' => 'list_tasks', 'arguments' => '{}'])->assertStatus(423);
        $this->post('/mcp/runs/'.$first->id.'/decide', ['approve' => 1])->assertStatus(423);
        $this->assertSame('awaiting_approval', $first->fresh()->status);
        $this->post('/mcp/runs/'.$second->id.'/decide', ['approve' => 0])->assertRedirect();
        $this->assertSame('rejected', $second->fresh()->status);
        Http::assertNothingSent();
        $this->assertSame(2, McpRun::count());
    }

    public function test_paused_workspace_keeps_workflow_runs_waiting_until_resume(): void
    {
        $owner = $this->user('w@example.com');
        $other = $this->user('w2@example.com');
        $this->actingAs($owner)->post('/rules', ['name' => 'Low activity', 'condition' => 'event_below', 'window_hours' => 24, 'threshold' => 1])->assertRedirect();
        $rule = BusinessRule::firstOrFail();
        $this->post('/workflows', ['business_rule_id' => $rule->id, 'name' => 'Auto review', 'action' => 'create_review_item', 'requires_approval' => 0])->assertRedirect();
        $this->actingAs($other)->post('/rules', ['name' => 'Other low', 'condition' => 'event_below', 'window_hours' => 24, 'threshold' => 1])->assertRedirect();
        $otherRule = BusinessRule::where('organization_id', $other->organization_id)->firstOrFail();
        $this->post('/workflows', ['business_rule_id' => $otherRule->id, 'name' => 'Other review', 'action' => 'create_review_item', 'requires_approval' => 0])->assertRedirect();

        $this->actingAs($owner)->post('/control/pause', ['reason' => 'Pause test', 'confirm' => 1]);
        app(RuleEngine::class)->evaluate($owner->organization_id, $rule->id);
        app(RuleEngine::class)->evaluate($other->organization_id, $otherRule->id);
        $engine = app(WorkflowEngine::class);
        $this->assertSame(1, $engine->tick());
        $mine = WorkflowRun::whereIn('workflow_id', DB::table('workflows')->where('business_rule_id', $rule->id)->pluck('id'))->firstOrFail();
        $this->assertSame('queued', $mine->fresh()->status);
        $this->assertDatabaseCount('workflow_review_items', 1);

        // A paused workspace with a long queue must not block other workspaces.
        $otherWorkflow = DB::table('workflows')->where('business_rule_id', $otherRule->id)->value('id');
        $myWorkflow = DB::table('workflows')->where('business_rule_id', $rule->id)->value('id');
        for ($i = 0; $i < 105; $i++) {
            $alert = DB::table('business_alerts')->insertGetId(['business_rule_id' => $rule->id, 'observed_count' => 0, 'window_start' => now()->subDay(), 'window_end' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('workflow_runs')->insert(['workflow_id' => $myWorkflow, 'business_alert_id' => $alert, 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
        }
        $late = DB::table('business_alerts')->insertGetId(['business_rule_id' => $otherRule->id, 'observed_count' => 0, 'window_start' => now()->subDay(), 'window_end' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $lateRun = DB::table('workflow_runs')->insertGetId(['workflow_id' => $otherWorkflow, 'business_alert_id' => $late, 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(1, $engine->tick());
        $this->assertSame('succeeded', DB::table('workflow_runs')->where('id', $lateRun)->value('status'));
        DB::table('workflow_runs')->where('workflow_id', $myWorkflow)->where('id', '!=', $mine->id)->delete();

        $this->post('/control/resume', ['confirm' => 1]);
        $this->assertSame(1, $engine->tick());
        $this->assertSame('succeeded', $mine->fresh()->status);
        $this->assertDatabaseCount('workflow_review_items', 3);
    }

    public function test_paused_workspace_blocks_workflow_approval_and_ai_requests(): void
    {
        Http::fake();
        $owner = $this->user('x@example.com');
        $this->actingAs($owner)->post('/rules', ['name' => 'Low', 'condition' => 'event_below', 'window_hours' => 24, 'threshold' => 1])->assertRedirect();
        $rule = BusinessRule::firstOrFail();
        $this->post('/workflows', ['business_rule_id' => $rule->id, 'name' => 'Needs approval', 'action' => 'create_review_item', 'requires_approval' => 1])->assertRedirect();
        app(RuleEngine::class)->evaluate($owner->organization_id, $rule->id);
        $run = WorkflowRun::firstOrFail();
        IntegrationConnection::create(['organization_id' => $owner->organization_id, 'provider' => 'openai', 'model' => 'example', 'credential' => 'key', 'enabled' => true]);

        $this->post('/control/pause', ['reason' => 'Freeze', 'confirm' => 1]);
        $this->post('/workflows/runs/'.$run->id.'/decide', ['approve' => 1])->assertStatus(423);
        $this->assertSame('awaiting_approval', $run->fresh()->status);
        $this->post('/ai/generate', ['provider' => 'openai', 'days' => 7, 'consent' => 1])->assertStatus(423);
        $this->assertDatabaseCount('ai_runs', 0);
        Http::assertNothingSent();
        $this->post('/workflows/runs/'.$run->id.'/decide', ['approve' => 0])->assertRedirect();
        $this->assertSame('rejected', $run->fresh()->status);
    }
}
