<?php
namespace Tests\Feature;

use App\FluxIntelligence\RuleEngine;
use App\Models\BusinessRule;
use App\Models\McpConnection;
use App\Models\McpRun;
use App\Models\Organization;
use App\Models\ToolConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActivityFeedTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'owner', ?int $org = null): User
    {
        $org ??= Organization::create(['name' => $email, 'slug' => $email])->id;
        $u = new User(['name' => 'Person '.$email, 'email' => $email, 'password' => 'secure-password-123']);
        $u->organization_id = $org; $u->role = $role; $u->is_active = true; $u->save();
        return $u;
    }

    public function test_feed_is_owner_only_plain_language_and_tenant_scoped(): void
    {
        $owner = $this->user('owner@example.com');
        $member = $this->user('member@example.com', 'member', $owner->organization_id);
        $other = $this->user('other@example.com');

        $this->actingAs($member)->get('/activity')->assertForbidden();
        $this->actingAs($owner)->get('/activity')->assertOk()->assertSee('Nothing happened in this period');

        $c = McpConnection::create(['organization_id' => $owner->organization_id, 'endpoint' => 'https://mcp.example.com/mcp', 'credential' => 's', 'tools' => ['names' => ['refund_payment', 'get_time']]]);
        McpRun::create(['mcp_connection_id' => $c->id, 'tool' => 'refund_payment', 'arguments' => '{}', 'configuration_digest' => str_repeat('a', 64), 'status' => 'awaiting_approval', 'requested_by' => $owner->id]);
        McpRun::create(['mcp_connection_id' => $c->id, 'tool' => 'get_time', 'arguments' => '{}', 'configuration_digest' => str_repeat('a', 64), 'status' => 'succeeded', 'requested_by' => $owner->id, 'approved_by' => $owner->id, 'approved_at' => now(), 'auto_approved' => true]);
        $oc = McpConnection::create(['organization_id' => $other->organization_id, 'endpoint' => 'https://secret.example.org/mcp', 'credential' => 's', 'tools' => ['names' => ['private_tool']]]);
        McpRun::create(['mcp_connection_id' => $oc->id, 'tool' => 'private_tool', 'arguments' => '{}', 'configuration_digest' => str_repeat('b', 64), 'status' => 'succeeded', 'requested_by' => $other->id]);

        $tc = ToolConnection::create(['organization_id' => $owner->organization_id, 'driver' => 'github', 'resource' => 'owner/private-repo', 'credential' => 'token']);
        DB::table('sync_runs')->insert(['tool_connection_id' => $tc->id, 'status' => 'failed', 'error_code' => 'auth', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($owner)->post('/rules', ['name' => 'Quiet day', 'condition' => 'event_below', 'window_hours' => 24, 'threshold' => 1])->assertRedirect();
        app(RuleEngine::class)->evaluate($owner->organization_id, BusinessRule::firstOrFail()->id);
        $this->post('/control/pause', ['reason' => 'Checking refunds', 'confirm' => 1]);

        $response = $this->get('/activity')->assertOk();
        $response->assertSee('Waiting for approval: run “refund_payment” on mcp.example.com', false)
            ->assertSee('Ran “get_time” on mcp.example.com automatically (low risk)', false)
            ->assertSee('A github connection failed to import data')
            ->assertSee('Alert: rule “Quiet day” matched (0 observed)', false)
            ->assertSee('paused all AI and automation: Checking refunds')
            ->assertDontSee('private_tool')->assertDontSee('secret.example.org')->assertDontSee('private-repo');

        $this->actingAs($other)->get('/activity')->assertOk()->assertSee('private_tool')->assertDontSee('refund_payment')->assertDontSee('Quiet day');
    }

    public function test_period_filter_excludes_older_entries_and_rejects_unknown_periods(): void
    {
        $owner = $this->user('period@example.com');
        $c = McpConnection::create(['organization_id' => $owner->organization_id, 'endpoint' => 'https://mcp.example.com/mcp', 'credential' => 's', 'tools' => ['names' => ['old_tool', 'new_tool']]]);
        $old = McpRun::create(['mcp_connection_id' => $c->id, 'tool' => 'old_tool', 'arguments' => '{}', 'configuration_digest' => str_repeat('a', 64), 'status' => 'rejected', 'requested_by' => $owner->id]);
        DB::table('mcp_runs')->where('id', $old->id)->update(['updated_at' => now()->subDays(3)]);
        McpRun::create(['mcp_connection_id' => $c->id, 'tool' => 'new_tool', 'arguments' => '{}', 'configuration_digest' => str_repeat('a', 64), 'status' => 'tool_error', 'requested_by' => $owner->id]);

        $this->actingAs($owner)->get('/activity')->assertOk()->assertSee('new_tool')->assertDontSee('old_tool');
        $this->get('/activity?days=7')->assertOk()->assertSee('new_tool')->assertSee('Rejected: “old_tool”', false);
        $this->get('/activity?days=999')->assertOk()->assertDontSee('old_tool');
    }
}
