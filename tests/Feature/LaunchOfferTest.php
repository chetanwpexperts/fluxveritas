<?php
namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Portal\LaunchOffer;
use App\Portal\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class LaunchOfferTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'owner', ?int $org = null): User
    {
        $org ??= Organization::create(['name' => 'Org '.$email, 'slug' => $email])->id;
        $u = new User(['name' => 'Person', 'email' => $email, 'password' => 'secure-password-123']);
        $u->organization_id = $org; $u->role = $role; $u->is_active = true; $u->save();
        return $u;
    }

    private function verify(User $u)
    {
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), ['id' => $u->id, 'hash' => sha1($u->email)]);
        return $this->actingAs($u)->get($url);
    }

    public function test_owner_gets_team_free_for_six_months_after_verifying_email_once(): void
    {
        $this->get('/')->assertOk()->assertSee('Launch offer:')->assertSee('100 places left');
        $owner = $this->user('owner@example.com');
        $member = $this->user('member@example.com', 'member', $owner->organization_id);
        $other = $this->user('other-owner@example.com');

        $this->verify($member)->assertRedirect(route('account.security'));
        $this->assertSame('free', PlanCatalog::plan($owner->organization_id));

        $this->verify($owner)->assertRedirect(route('account.security'))->assertSessionHas('status', fn ($s) => str_contains($s, 'launch offer'));
        $this->assertSame('team', PlanCatalog::plan($owner->organization_id));
        $ends = LaunchOffer::endsAt($owner->organization_id);
        $this->assertTrue($ends->between(now()->addMonths(6)->subDay(), now()->addMonths(6)->addDay()));
        $this->assertSame(99, LaunchOffer::placesLeft());
        $this->actingAs($owner)->get('/billing')->assertOk()->assertSee('Launch offer:')->assertSee($ends->format('j M Y'));

        // A second grant for the same workspace does nothing.
        $this->assertFalse(LaunchOffer::grant($owner->organization_id));
        $this->assertSame(99, LaunchOffer::placesLeft());
        $this->get('/')->assertSee('99 places left');
        $this->verify($other);
        $this->assertSame(98, LaunchOffer::placesLeft());
    }

    public function test_cap_is_respected_and_the_offer_disappears_when_full(): void
    {
        config(['portal.launch_offer.cap' => 1]);
        $a = $this->user('a@example.com');
        $b = $this->user('b@example.com');
        $this->assertTrue(LaunchOffer::grant($a->organization_id));
        $this->assertFalse(LaunchOffer::grant($b->organization_id));
        $this->assertSame('free', PlanCatalog::plan($b->organization_id));
        $this->get('/')->assertOk()->assertDontSee('Launch offer:');

        config(['portal.launch_offer.cap' => 100, 'portal.launch_offer.enabled' => false]);
        $this->assertFalse(LaunchOffer::grant($b->organization_id));
        $this->get('/')->assertOk()->assertDontSee('Launch offer:');
    }

    public function test_paid_or_suspended_workspaces_are_skipped_and_the_offer_expires_to_free(): void
    {
        $paid = $this->user('paid@example.com');
        PlanCatalog::assign($paid->organization_id, 'business');
        $this->assertFalse(LaunchOffer::grant($paid->organization_id));
        $suspended = $this->user('sus@example.com');
        DB::table('organizations')->where('id', $suspended->organization_id)->update(['suspended_at' => now()]);
        $this->assertFalse(LaunchOffer::grant($suspended->organization_id));

        $a = $this->user('a@example.com');
        $b = $this->user('b@example.com');
        LaunchOffer::grant($a->organization_id);
        LaunchOffer::grant($b->organization_id);
        DB::table('organizations')->whereIn('id', [$a->organization_id, $b->organization_id])->update(['offer_ends_at' => now()->subMinute()]);
        // The platform admin moved B to Business by hand: that choice stays.
        $admin = $this->user('admin@example.com');
        DB::table('users')->where('id', $admin->id)->update(['is_platform_admin' => true, 'email_verified_at' => now()]);
        app(\App\Portal\PlatformAdmin::class)->changePlan($admin->fresh(), $b->organization_id, 'business', null);

        $this->artisan('outraq:launch-offer:expire')->assertExitCode(0);
        $this->assertSame('free', PlanCatalog::plan($a->organization_id));
        $this->assertNull(LaunchOffer::endsAt($a->organization_id));
        $this->assertSame('business', PlanCatalog::plan($b->organization_id));
        $this->assertNotNull(DB::table('organizations')->where('id', $a->organization_id)->value('offer_granted_at'));
        $this->assertFalse(LaunchOffer::grant($a->organization_id), 'A workspace gets the offer only once.');
    }
}
