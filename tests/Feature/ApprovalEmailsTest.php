<?php
namespace Tests\Feature;

use App\FluxIntelligence\RuleEngine;
use App\FluxMcp\EndpointPolicy;
use App\Mail\ApprovalDigest;
use App\Models\BusinessRule;
use App\Models\McpConnection;
use App\Models\Organization;
use App\Models\User;
use App\Portal\ApprovalNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ApprovalEmailsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'owner', ?int $org = null, bool $verified = true, bool $active = true): User
    {
        $org ??= Organization::create(['name' => 'Org '.$email, 'slug' => $email])->id;
        $u = new User(['name' => 'Person '.$email, 'email' => $email, 'password' => 'secure-password-123']);
        $u->organization_id = $org; $u->role = $role; $u->is_active = $active;
        $u->email_verified_at = $verified ? now() : null;
        $u->save();
        return $u;
    }

    private function pendingWorkflow(User $owner, string $rule = 'Refund requests'): void
    {
        $this->actingAs($owner)->post('/rules', ['name' => $rule, 'condition' => 'event_below', 'window_hours' => 24, 'threshold' => 1])->assertRedirect();
        $r = BusinessRule::where('organization_id', $owner->organization_id)->where('name', $rule)->firstOrFail();
        $this->post('/workflows', ['business_rule_id' => $r->id, 'name' => 'Review '.$rule, 'action' => 'create_review_item', 'requires_approval' => 1])->assertRedirect();
        app(RuleEngine::class)->evaluate($owner->organization_id, $r->id);
    }

    public function test_owners_get_one_summary_and_nobody_else(): void
    {
        Mail::fake();
        $owner = $this->user('owner@example.com');
        $org = $owner->organization_id;
        $this->user('second-owner@example.com', 'owner', $org);
        $this->user('member@example.com', 'member', $org);
        $this->user('unverified-owner@example.com', 'owner', $org, false);
        $this->user('inactive-owner@example.com', 'owner', $org, true, false);
        $other = $this->user('other@example.com');

        $this->pendingWorkflow($owner, 'Refund requests');
        $this->pendingWorkflow($owner, 'Failed payments');
        $this->assertDatabaseCount('approval_notices', 2);

        $this->assertSame(1, app(ApprovalNotices::class)->dispatchDue());
        Mail::assertSent(ApprovalDigest::class, 1);
        Mail::assertSent(ApprovalDigest::class, function (ApprovalDigest $mail) use ($other) {
            $to = collect($mail->to)->pluck('address')->sort()->values()->all();
            return $to === ['owner@example.com', 'second-owner@example.com'] && $mail->total === 2
                && !$mail->hasTo($other->email);
        });
        $rendered = view('mail.approval-digest', ['workspace' => 'Org owner@example.com', 'items' => DB::table('approval_notices')->get()->all(), 'total' => 2])->render();
        $this->assertStringContainsString('Automation “Review Refund requests”, triggered by the rule “Refund requests”', $rendered);
        $this->assertStringContainsString('2 requests are waiting for your approval', $rendered);

        // Already sent: nothing new goes out.
        $this->assertSame(0, app(ApprovalNotices::class)->dispatchDue());
        Mail::assertSent(ApprovalDigest::class, 1);
    }

    public function test_emails_are_rate_limited_and_can_be_turned_off_by_owners_only(): void
    {
        Mail::fake();
        $owner = $this->user('rate@example.com');
        $member = $this->user('rate-member@example.com', 'member', $owner->organization_id);
        $this->pendingWorkflow($owner, 'First');
        $this->assertSame(1, app(ApprovalNotices::class)->dispatchDue());

        $this->pendingWorkflow($owner, 'Second');
        $this->assertSame(0, app(ApprovalNotices::class)->dispatchDue(), 'second email waits for the 5-minute gap');
        $this->travel(6)->minutes();
        $this->assertSame(1, app(ApprovalNotices::class)->dispatchDue());
        Mail::assertSent(ApprovalDigest::class, 2);

        $this->actingAs($member)->post('/control/approval-emails', ['enabled' => 0])->assertForbidden();
        $this->actingAs($owner)->get('/control')->assertOk()->assertSee('Turn approval emails off');
        $this->post('/control/approval-emails', ['enabled' => 0])->assertRedirect('/control');
        $this->get('/control')->assertSee('Turn approval emails on');
        $this->travel(6)->minutes();
        $this->pendingWorkflow($owner, 'Third');
        $this->assertSame(0, app(ApprovalNotices::class)->dispatchDue());
        Mail::assertSent(ApprovalDigest::class, 2);
        $this->assertSame(0, DB::table('approval_notices')->whereNull('sent_at')->count(), 'switched-off items are settled, not sent later');
    }

    public function test_mcp_requests_notify_without_arguments_and_auto_approved_runs_do_not(): void
    {
        Mail::fake();
        config(['fluxmcp.hosts' => ['mcp.example.com'], 'fluxmcp.execution_enabled' => true]);
        $this->partialMock(EndpointPolicy::class, fn ($mock) => $mock->shouldReceive('resolve')->andReturn('93.184.216.34'));
        Http::fake(function ($request) {
            return match ($request['method']) {
                'initialize' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['protocolVersion' => '2025-06-18', 'capabilities' => ['tools' => []]]], 200, ['Content-Type' => 'application/json']),
                'notifications/initialized' => Http::response('', 202),
                default => Http::response(['jsonrpc' => '2.0', 'id' => 2, 'result' => ['content' => [['type' => 'text', 'text' => 'ok']]]], 200, ['Content-Type' => 'application/json']),
            };
        });
        $owner = $this->user('mcp@example.com');
        $c = McpConnection::create(['organization_id' => $owner->organization_id, 'endpoint' => 'https://mcp.example.com/mcp', 'credential' => 's', 'tools' => ['names' => ['refund_payment', 'get_time']]]);
        $this->actingAs($owner)->post('/mcp/'.$c->id.'/permissions', ['tools' => ['refund_payment', 'get_time'], 'risk' => [0 => 'high', 1 => 'low'], 'auto_run_low' => 1])->assertRedirect();
        $this->post('/mcp/'.$c->id.'/request', ['tool' => 'get_time', 'arguments' => '{}'])->assertRedirect();
        $this->assertDatabaseCount('approval_notices', 0);
        $this->post('/mcp/'.$c->id.'/request', ['tool' => 'refund_payment', 'arguments' => '{"amount":5000,"customer":"Acme Corp"}'])->assertRedirect();
        $notice = DB::table('approval_notices')->firstOrFail();
        $this->assertSame('AI tool “refund_payment” on mcp.example.com', $notice->summary);
        $this->assertSame('high', $notice->risk);
        $this->assertSame(1, app(ApprovalNotices::class)->dispatchDue());
        $rendered = view('mail.approval-digest', ['workspace' => 'W', 'items' => [$notice], 'total' => 1])->render();
        $this->assertStringContainsString('(High risk)', $rendered);
        $this->assertStringNotContainsString('5000', $rendered);
        $this->assertStringNotContainsString('Acme', $rendered);
    }

    public function test_failed_sends_retry_and_stop_after_limit(): void
    {
        $owner = $this->user('fail@example.com');
        $this->pendingWorkflow($owner);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        for ($i = 0; $i < 7; $i++) {
            app(ApprovalNotices::class)->dispatchDue();
        }
        $row = DB::table('approval_notices')->firstOrFail();
        $this->assertNull($row->sent_at);
        $this->assertSame(ApprovalNotices::MAX_ATTEMPTS, (int) $row->attempts);
    }
}
