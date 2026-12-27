<?php
namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Models\WebhookSource;
use App\Portal\AutomationPause;
use App\Portal\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'secure-password-123';

    private function user(string $email, string $role = 'owner', ?int $org = null, bool $admin = false): User
    {
        $org ??= Organization::create(['name' => 'Org '.$email, 'slug' => $email])->id;
        $u = new User(['name' => 'Person '.$email, 'email' => $email, 'password' => self::PASSWORD]);
        $u->organization_id = $org; $u->role = $role; $u->is_active = true; $u->email_verified_at = now();
        $u->is_platform_admin = $admin;
        if ($admin) {
            // Platform admin needs two-factor login.
            $u->two_factor_secret = \Illuminate\Support\Facades\Crypt::encryptString(\App\Portal\Totp::newSecret());
            $u->two_factor_confirmed_at = now();
        }
        $u->save();
        return $u;
    }

    public function test_only_platform_admins_see_the_area_and_it_shows_no_customer_records(): void
    {
        $admin = $this->user('admin@example.com', admin: true);
        $customer = $this->user('owner@customer.test');
        $this->actingAs($customer)->post('/projects', ['name' => 'Secret launch project'])->assertRedirect();

        $this->actingAs($customer)->get('/platform')->assertNotFound();
        $this->actingAs($customer)->get('/platform/workspaces/'.$customer->organization_id)->assertNotFound();
        $this->actingAs($customer)->get('/dashboard')->assertOk()->assertDontSee('Platform admin');
        $noTwoFactor = $this->user('admin-without-2fa@example.com');
        \Illuminate\Support\Facades\DB::table('users')->where('id', $noTwoFactor->id)->update(['is_platform_admin' => true]);
        $this->actingAs($noTwoFactor->fresh())->get('/platform')->assertRedirect('/account/security');

        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Platform admin');
        $this->actingAs($admin)->get('/platform')->assertOk()->assertSee('Org owner@customer.test')->assertSee('owner@customer.test');
        $this->actingAs($admin)->get('/platform?q=customer.test')->assertOk()->assertSee('owner@customer.test')->assertDontSee('Org admin@example.com');
        $this->actingAs($admin)->get('/platform/workspaces/'.$customer->organization_id)->assertOk()
            ->assertSee('owner@customer.test')->assertSee('Stored events')->assertDontSee('Secret launch project');

        $this->assertFalse((new User(['name' => 'x', 'email' => 'x@example.com', 'password' => self::PASSWORD, 'is_platform_admin' => true]))->is_platform_admin ?? false);
    }

    public function test_plan_change_needs_the_admins_password_and_is_recorded(): void
    {
        $admin = $this->user('admin@example.com', admin: true);
        $customer = $this->user('owner@customer.test');
        $org = $customer->organization_id;

        $this->actingAs($admin)->from('/platform/workspaces/'.$org)->post('/platform/workspaces/'.$org.'/plan', ['plan' => 'team', 'current_password' => 'wrong-password-000'])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('free', PlanCatalog::plan($org));

        $this->actingAs($admin)->post('/platform/workspaces/'.$org.'/plan', ['plan' => 'team', 'current_password' => self::PASSWORD])->assertRedirect();
        $this->assertSame('team', PlanCatalog::plan($org));
        $this->assertDatabaseHas('platform_admin_actions', ['admin_id' => $admin->id, 'action' => 'plan_changed', 'organization_id' => $org, 'detail' => 'free → team']);

        $this->actingAs($admin)->post('/platform/workspaces/'.$org.'/plan', ['plan' => 'gold', 'current_password' => self::PASSWORD])->assertSessionHasErrors('plan');
        $this->actingAs($admin)->post('/platform/workspaces/'.$admin->organization_id.'/plan', ['plan' => 'team', 'current_password' => self::PASSWORD])->assertStatus(422);
        $this->actingAs($customer)->post('/platform/workspaces/'.$org.'/plan', ['plan' => 'business', 'current_password' => self::PASSWORD])->assertNotFound();
        $this->assertSame('team', PlanCatalog::plan($org));
    }

    public function test_suspending_a_workspace_blocks_members_automation_and_webhooks_until_reactivated(): void
    {
        $admin = $this->user('admin@example.com', admin: true);
        $customer = $this->user('owner@customer.test');
        $member = $this->user('member@customer.test', 'member', $customer->organization_id);
        $org = $customer->organization_id;
        $source = WebhookSource::create(['organization_id' => $org, 'public_id' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'Store', 'secret' => str_repeat('k', 40), 'mapping' => []]);
        $send = function () use ($source) {
            $ts = (string) now()->timestamp; $body = '{"type":"order.created"}';
            return $this->call('POST', '/api/fluxconnect/webhooks/'.$source->public_id, [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_X_FLUX_TIMESTAMP' => $ts,
                'HTTP_X_FLUX_SIGNATURE' => hash_hmac('sha256', $ts.'.'.$body, str_repeat('k', 40)),
            ], $body)->getStatusCode();
        };
        $this->assertNotSame(401, $send(), 'A correctly signed delivery is accepted past signature checks while active.');

        $this->actingAs($admin)->post('/platform/workspaces/'.$org.'/suspend', ['reason' => '', 'current_password' => self::PASSWORD])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post('/platform/workspaces/'.$org.'/suspend', ['reason' => 'Payment dispute', 'current_password' => self::PASSWORD])->assertRedirect();

        $this->actingAs($customer)->get('/dashboard')->assertForbidden();
        $this->actingAs($member)->get('/projects')->assertForbidden();
        $this->assertTrue(app(AutomationPause::class)->paused($org));
        $this->assertSame(401, $send());
        $this->assertDatabaseHas('platform_admin_actions', ['action' => 'workspace_suspended', 'organization_id' => $org, 'detail' => 'Payment dispute']);

        $this->actingAs($admin)->post('/platform/workspaces/'.$org.'/reactivate', ['current_password' => self::PASSWORD])->assertRedirect();
        $this->actingAs($customer)->get('/dashboard')->assertOk();
        $this->assertFalse(app(AutomationPause::class)->paused($org));

        $this->actingAs($admin)->post('/platform/workspaces/'.$admin->organization_id.'/suspend', ['reason' => 'Test', 'current_password' => self::PASSWORD])->assertStatus(422);
        $this->assertNull(DB::table('organizations')->where('id', $admin->organization_id)->value('suspended_at'));
    }

    public function test_suspending_one_account_and_tenant_checks(): void
    {
        $admin = $this->user('admin@example.com', admin: true);
        $customer = $this->user('owner@customer.test');
        $member = $this->user('member@customer.test', 'member', $customer->organization_id);
        $other = $this->user('owner@other.test');
        $org = $customer->organization_id;

        $this->actingAs($admin)->post('/platform/workspaces/'.$org.'/users/'.$member->id, ['active' => 0, 'reason' => 'Spam', 'current_password' => self::PASSWORD])->assertRedirect();
        $this->assertFalse((bool) $member->fresh()->is_active);
        $this->actingAs($member->fresh())->get('/dashboard')->assertForbidden();
        $this->actingAs($customer)->get('/dashboard')->assertOk();
        $this->assertDatabaseHas('platform_admin_actions', ['action' => 'user_suspended', 'target_user_id' => $member->id, 'organization_id' => $org]);

        // A user ID from another workspace is refused, so the audit row always names the right workspace.
        $this->actingAs($admin)->post('/platform/workspaces/'.$org.'/users/'.$other->id, ['active' => 0, 'reason' => 'Spam', 'current_password' => self::PASSWORD])->assertNotFound();
        $this->assertTrue((bool) $other->fresh()->is_active);
        $this->actingAs($admin)->post('/platform/workspaces/'.$admin->organization_id.'/users/'.$admin->id, ['active' => 0, 'reason' => 'x', 'current_password' => self::PASSWORD])->assertStatus(422);
        $this->assertTrue((bool) $admin->fresh()->is_active);
    }

    public function test_admin_is_granted_only_from_the_server_console(): void
    {
        $user = $this->user('chetan@example.com');
        $unverified = $this->user('new@example.com');
        DB::table('users')->where('id', $unverified->id)->update(['email_verified_at' => null]);

        $this->artisan('outraq:platform-admin', ['email' => 'chetan@example.com'])->assertExitCode(0);
        $this->assertFalse((bool) $user->fresh()->is_platform_admin);
        $this->artisan('outraq:platform-admin', ['email' => 'new@example.com', '--apply' => true])->assertExitCode(1);
        $this->artisan('outraq:platform-admin', ['email' => 'nobody@example.com', '--apply' => true])->assertExitCode(1);

        $this->artisan('outraq:platform-admin', ['email' => 'chetan@example.com', '--apply' => true])->assertExitCode(0);
        $this->assertTrue((bool) $user->fresh()->is_platform_admin);
        $this->assertDatabaseHas('platform_admin_actions', ['action' => 'admin_granted', 'target_user_id' => $user->id]);
        $this->artisan('outraq:platform-admin', ['email' => 'chetan@example.com', '--revoke' => true, '--apply' => true])->assertExitCode(0);
        $this->assertFalse((bool) $user->fresh()->is_platform_admin);
        $this->actingAs($user->fresh())->get('/platform')->assertNotFound();
    }
}
