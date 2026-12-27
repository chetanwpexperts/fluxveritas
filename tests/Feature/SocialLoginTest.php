<?php
namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Portal\LaunchOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocialLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'google-client', 'services.google.client_secret' => 'google-secret',
            'services.facebook.client_id' => '123', 'services.facebook.client_secret' => 'fb-secret']);
    }

    private function user(string $email, bool $twoFactor = false): User
    {
        $org = Organization::create(['name' => 'Org '.$email, 'slug' => $email]);
        $u = new User(['name' => 'Person', 'email' => $email, 'password' => 'secure-password-123']);
        $u->organization_id = $org->id; $u->role = 'owner'; $u->is_active = true; $u->email_verified_at = now();
        if ($twoFactor) {
            $u->two_factor_secret = Crypt::encryptString(\App\Portal\Totp::newSecret()); $u->two_factor_confirmed_at = now();
        }
        $u->save();
        return $u;
    }

    private function fakeGoogle(string $sub, string $email, bool $verified = true): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory(app('events'))); // fresh fakes, so earlier stubs do not answer
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'g-token', 'token_type' => 'Bearer']),
            'openidconnect.googleapis.com/*' => Http::response(['sub' => $sub, 'email' => $email, 'email_verified' => $verified, 'name' => 'Gina Google']),
        ]);
    }

    private function fakeFacebook(string $id, ?string $email): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake([
            'graph.facebook.com/oauth/access_token*' => Http::response(['access_token' => 'f-token']),
            'graph.facebook.com/me*' => Http::response(array_filter(['id' => $id, 'name' => 'Fay Book', 'email' => $email])),
        ]);
    }

    private function start(string $provider): string
    {
        $location = $this->get('/auth/'.$provider)->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith($provider === 'google' ? 'https://accounts.google.com/' : 'https://www.facebook.com/', $location);
        return session('social_auth')['state'];
    }

    public function test_buttons_only_show_when_configured(): void
    {
        $this->get('/login')->assertSee('Continue with Google')->assertSee('Continue with Facebook');
        config(['services.facebook.client_secret' => null]);
        $this->get('/login')->assertSee('Continue with Google')->assertDontSee('Continue with Facebook');
        $this->get('/auth/facebook')->assertNotFound();
    }

    public function test_new_google_user_signs_up_with_verified_email_and_offer_request(): void
    {
        $state = $this->start('google');
        $this->assertStringContainsString('code_challenge_method=S256', $this->get('/auth/google')->headers->get('Location'));
        $state = session('social_auth')['state'];
        $this->fakeGoogle('g-1', 'gina@gmail.com');
        $this->get('/auth/google/callback?state=wrong&code=abc')->assertRedirect('/login');
        $this->assertGuest();

        $state = $this->start('google');
        $this->get('/auth/google/callback?state='.$state.'&code=abc')->assertRedirect('/auth-finish');
        $this->get('/auth-finish')->assertOk()->assertSee('gina@gmail.com');
        $this->post('/auth-finish', ['organization' => 'Gina Shop', 'name' => 'Gina'])->assertRedirect('/dashboard');
        $user = User::where('email', 'gina@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('owner', $user->role);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);
        $this->assertSame('pending', LaunchOffer::status($user->organization_id));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'oauth2.googleapis.com/token') && $r['code_verifier'] !== null);
    }

    public function test_google_links_to_existing_verified_email_and_two_factor_still_applies(): void
    {
        $u = $this->user('owner@gmail.com', twoFactor: true);
        $state = $this->start('google');
        $this->fakeGoogle('g-2', 'Owner@gmail.com');
        $this->get('/auth/google/callback?state='.$state.'&code=abc')->assertRedirect('/two-factor');
        $this->assertGuest();
        $this->assertDatabaseHas('social_accounts', ['user_id' => $u->id, 'provider' => 'google']);

        // An unverified Google email never opens an existing account.
        $v = $this->user('other@gmail.com');
        $state = $this->start('google');
        $this->fakeGoogle('g-3', 'other@gmail.com', false);
        $this->get('/auth/google/callback?state='.$state.'&code=abc')->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_facebook_never_takes_over_an_existing_email_and_blocks_temporary_emails(): void
    {
        $this->user('owner@example.com');
        $state = $this->start('facebook');
        $this->fakeFacebook('111', 'owner@example.com');
        $this->get('/auth/facebook/callback?state='.$state.'&code=abc')->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();

        $state = $this->start('facebook');
        $this->fakeFacebook('222', 'someone@mailinator.com');
        $this->get('/auth/facebook/callback?state='.$state.'&code=abc')->assertRedirect('/login')->assertSessionHasErrors('email');

        $state = $this->start('facebook');
        $this->fakeFacebook('333', 'fay@example.com');
        $this->get('/auth/facebook/callback?state='.$state.'&code=abc')->assertRedirect('/auth-finish');
        $this->post('/auth-finish', ['organization' => 'Fay Co', 'name' => 'Fay'])->assertRedirect('/dashboard');
        $fay = User::where('email', 'fay@example.com')->firstOrFail();
        $this->assertNull($fay->email_verified_at, 'Facebook email still has to be confirmed by us.');
        $this->assertSame('none', LaunchOffer::status($fay->organization_id));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'graph.facebook.com/me') && str_contains($r->url(), 'appsecret_proof='));
        $this->post('/logout');

        // Signing in again with the same Facebook account.
        $state = $this->start('facebook');
        $this->fakeFacebook('333', 'fay@example.com');
        $this->get('/auth/facebook/callback?state='.$state.'&code=abc')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($fay);
    }

    public function test_connect_and_disconnect_from_account_security(): void
    {
        $u = $this->user('owner@example.com');
        $other = $this->user('other@example.com');
        DB::table('social_accounts')->insert(['user_id' => $other->id, 'provider' => 'facebook', 'provider_user_id' => '999', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($u)->get('/account/security')->assertSee('Connect Google');
        $state = $this->start('google');
        $this->fakeGoogle('g-9', 'different@gmail.com');
        $this->get('/auth/google/callback?state='.$state.'&code=abc')->assertRedirect('/account/security');
        $this->assertDatabaseHas('social_accounts', ['user_id' => $u->id, 'provider' => 'google', 'provider_user_id' => 'g-9']);

        $state = $this->start('facebook');
        $this->fakeFacebook('999', 'x@example.com');
        $this->get('/auth/facebook/callback?state='.$state.'&code=abc')->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('social_accounts', ['user_id' => $u->id, 'provider' => 'facebook']);

        $this->post('/account/social/google/disconnect')->assertRedirect('/account/security');
        $this->assertDatabaseMissing('social_accounts', ['user_id' => $u->id, 'provider' => 'google']);
    }
}
