<?php
namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Portal\Totp;
use App\Portal\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'secure-password-123';

    private function user(string $email, string $role = 'owner', ?int $org = null): User
    {
        $org ??= Organization::create(['name' => 'Org '.$email, 'slug' => $email])->id;
        $u = new User(['name' => 'Person', 'email' => $email, 'password' => self::PASSWORD]);
        $u->organization_id = $org; $u->role = $role; $u->is_active = true; $u->email_verified_at = now(); $u->save();
        return $u;
    }

    private function enable(User $u): string
    {
        $this->actingAs($u)->post('/account/two-factor/start', ['current_password' => self::PASSWORD])->assertRedirect('/account/security');
        $secret = TwoFactor::pendingSecret($u->fresh());
        $this->assertNotNull($secret);
        $this->get('/account/security')->assertOk()->assertSee(trim(chunk_split($secret, 4, ' ')));
        $this->post('/account/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/account/two-factor/confirm', ['code' => Totp::code($secret, Totp::step() - 1)])->assertOk()->assertSee('Two-factor login is on');
        $this->assertTrue(TwoFactor::enabled($u->fresh()));
        return $secret;
    }

    public function test_rfc_6238_reference_codes(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertSame('005924', Totp::code($secret, intdiv(1234567890, 30)));
        $this->assertSame('279037', Totp::code($secret, intdiv(2000000000, 30)));
    }

    public function test_setup_then_login_needs_the_code_and_codes_work_once(): void
    {
        $u = $this->user('owner@example.com');
        $secret = $this->enable($u);
        $this->assertStringNotContainsString($secret, (string) DB::table('users')->where('id', $u->id)->value('two_factor_secret'), 'Secret is encrypted at rest.');
        $this->assertArrayNotHasKey('two_factor_secret', $u->fresh()->toArray());
        $this->post('/logout');

        $this->post('/login', $this->challenge('/login') + ['email' => 'owner@example.com', 'password' => self::PASSWORD])->assertRedirect('/two-factor');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->post('/two-factor', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $code = Totp::code($secret, Totp::step());
        $this->post('/two-factor', ['code' => $code])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($u);
        $this->post('/logout');

        // The same code cannot be used again (replay).
        $this->post('/login', $this->challenge('/login') + ['email' => 'owner@example.com', 'password' => self::PASSWORD])->assertRedirect('/two-factor');
        $this->post('/two-factor', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_recovery_code_works_once_and_too_many_wrong_codes_end_the_attempt(): void
    {
        $u = $this->user('owner@example.com');
        $secret = $this->enable($u);
        $codes = $this->post('/account/two-factor/recovery', ['current_password' => self::PASSWORD])->assertOk()->viewData('codes');
        $this->assertCount(8, $codes);
        $this->assertSame(8, TwoFactor::recoveryLeft($u->fresh()));
        $this->post('/logout');

        $this->post('/login', $this->challenge('/login') + ['email' => 'owner@example.com', 'password' => self::PASSWORD]);
        $this->post('/two-factor', ['code' => strtolower($codes[0])])->assertRedirect('/dashboard');
        $this->assertSame(7, TwoFactor::recoveryLeft($u->fresh()));
        $this->post('/logout');
        $this->travel(61)->seconds(); // the code form is also rate limited (5 per minute)
        $this->post('/login', $this->challenge('/login') + ['email' => 'owner@example.com', 'password' => self::PASSWORD]);
        $this->post('/two-factor', ['code' => $codes[0]])->assertSessionHasErrors('code');
        for ($i = 0; $i < 3; $i++) {
            $this->post('/two-factor', ['code' => 'WRONG-CODE'])->assertSessionHasErrors('code');
        }
        $this->post('/two-factor', ['code' => 'WRONG-CODE'])->assertRedirect('/login');
        $this->post('/two-factor', ['code' => Totp::code($secret, Totp::step())])->assertStatus(429);
        $this->travel(61)->seconds();
        $this->post('/two-factor', ['code' => Totp::code($secret, Totp::step())])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_owner_can_require_two_factor_for_the_workspace(): void
    {
        $owner = $this->user('owner@example.com');
        $member = $this->user('member@example.com', 'member', $owner->organization_id);
        $this->actingAs($owner)->post('/account/two-factor/workspace', ['required' => 1, 'current_password' => self::PASSWORD])->assertSessionHasErrors('required');
        $this->enable($owner);
        $this->actingAs($owner)->post('/account/two-factor/workspace', ['required' => 1, 'current_password' => self::PASSWORD])->assertRedirect();
        $this->actingAs($member)->post('/account/two-factor/workspace', ['required' => 0, 'current_password' => self::PASSWORD])->assertForbidden();

        $this->actingAs($member)->get('/projects')->assertRedirect('/account/security');
        $this->actingAs($member)->get('/account/security')->assertOk()->assertSee('Set up two-factor login');
        $this->actingAs($owner)->get('/projects')->assertOk();
        // Owner cannot switch their own 2FA off while the workspace requires it.
        $this->actingAs($owner)->post('/account/two-factor/disable', ['current_password' => self::PASSWORD, 'code' => '000000'])->assertSessionHasErrors('code');
        $this->assertTrue(TwoFactor::enabled($owner->fresh()));
    }

    public function test_turning_off_needs_password_and_a_valid_code(): void
    {
        $u = $this->user('owner@example.com');
        $secret = $this->enable($u);
        $this->actingAs($u)->post('/account/two-factor/disable', ['current_password' => 'wrong-password-000', 'code' => '000000'])->assertSessionHasErrors('current_password');
        $this->actingAs($u)->post('/account/two-factor/disable', ['current_password' => self::PASSWORD, 'code' => '000000'])->assertSessionHasErrors('code');
        $this->assertTrue(TwoFactor::enabled($u->fresh()));
        $this->actingAs($u)->post('/account/two-factor/disable', ['current_password' => self::PASSWORD, 'code' => Totp::code($secret, Totp::step() + 1)])->assertRedirect('/account/security');
        $this->assertFalse(TwoFactor::enabled($u->fresh()));
    }
}
