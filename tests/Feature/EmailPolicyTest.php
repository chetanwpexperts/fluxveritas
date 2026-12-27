<?php
namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Portal\EmailPolicy;
use App\Portal\LaunchOffer;
use App\Portal\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'owner'): User
    {
        $org = Organization::create(['name' => 'Org '.$email, 'slug' => $email]);
        $u = new User(['name' => 'Person', 'email' => $email, 'password' => 'secure-password-123']);
        $u->organization_id = $org->id; $u->role = $role; $u->is_active = true; $u->email_verified_at = now(); $u->save();
        return $u;
    }

    private function register(string $email)
    {
        return $this->post('/register', $this->challenge('/register') + ['organization' => 'Shop', 'name' => 'Owner', 'email' => $email,
            'password' => 'secure-password-123', 'password_confirmation' => 'secure-password-123']);
    }

    public function test_temporary_email_services_cannot_sign_up_or_be_invited(): void
    {
        foreach (['someone@mailinator.com', 'x@yopmail.com', 'y@inbox.10minutemail.com', 'z@TEMP-MAIL.ORG'] as $email) {
            $this->assertTrue(EmailPolicy::disposable($email), $email);
        }
        foreach (['owner@gmail.com', 'owner@outlook.com', 'info@chetanbuilds.com', 'a@yahoo.co.in'] as $email) {
            $this->assertFalse(EmailPolicy::disposable($email), $email);
        }
        $this->register('someone@mailinator.com')->assertSessionHasErrors(['email' => EmailPolicy::MESSAGE]);
        $this->assertGuest();
        $this->register('owner@gmail.com')->assertRedirect('/dashboard');

        $owner = User::where('email', 'owner@gmail.com')->firstOrFail();
        $this->actingAs($owner)->post('/members/invite', ['email' => 'helper@guerrillamail.com', 'role' => 'member'])->assertSessionHasErrors('email');
        $this->actingAs($owner)->post('/members/invite', ['email' => 'helper@gmail.com', 'role' => 'member'])->assertOk();
    }

    public function test_domains_that_cannot_receive_mail_are_refused_when_the_dns_check_is_on(): void
    {
        config(['portal.email_dns_check' => true]);
        // .invalid is reserved and never resolves.
        $this->assertFalse(EmailPolicy::receivesMail('owner@no-such-place.invalid'));
        $this->register('owner@no-such-place.invalid')->assertSessionHasErrors('email');
        config(['portal.email_dns_check' => false]);
        $this->assertTrue(EmailPolicy::receivesMail('owner@no-such-place.invalid'));
    }

    public function test_one_launch_offer_per_mailbox(): void
    {
        $this->assertSame(EmailPolicy::mailboxKey('name@gmail.com'), EmailPolicy::mailboxKey('N.a.me+offer2@googlemail.com'));
        $this->assertNotSame(EmailPolicy::mailboxKey('name@example.com'), EmailPolicy::mailboxKey('n.ame@example.com'));

        $first = $this->user('name+1@gmail.com');
        $second = $this->user('n.ame@gmail.com');
        $other = $this->user('someone.else@gmail.com');
        $this->assertTrue(LaunchOffer::grant($first->organization_id, $first->email));
        $this->assertFalse(LaunchOffer::grant($second->organization_id, $second->email));
        $this->assertSame('free', PlanCatalog::plan($second->organization_id));
        $this->assertTrue(LaunchOffer::grant($other->organization_id));

        // An account created before the rule, with a temporary address, gets no offer.
        $old = $this->user('old@mailinator.com');
        $this->assertFalse(LaunchOffer::grant($old->organization_id));
    }
}
