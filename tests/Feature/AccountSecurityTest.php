<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Hash;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Auth\Notifications\ResetPassword;
class AccountSecurityTest extends TestCase {
    use RefreshDatabase;
    private function owner(): User {
        $org=Organization::create(['name'=>'A','slug'=>'a']);
        $u=new User(['name'=>'Owner','email'=>'owner@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();return $u;
    }
    public function test_optional_verification_gate_and_signed_link(): void{
        Notification::fake();$u=$this->owner();
        config(['portal.launch_offer.enabled'=>false]); // the launch offer redirect is covered in LaunchOfferTest
        $this->actingAs($u)->get('/dashboard')->assertOk();
        config(['portal.require_verified_email'=>true]);
        $this->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->post('/email/verification-notification')->assertRedirect();
        Notification::assertSentTo($u,VerifyEmail::class);
        $this->get('/email/verify/'.$u->id.'/'.sha1($u->email))->assertForbidden();
        $url=URL::temporarySignedRoute('verification.verify',now()->addMinutes(60),['id'=>$u->id,'hash'=>sha1($u->email)]);
        $this->get($url)->assertRedirect(route('account.security'));
        $this->assertNotNull($u->fresh()->email_verified_at);
        $this->actingAs($u->fresh())->get('/dashboard')->assertOk();
    }
    public function test_reset_is_single_use_and_revokes_database_sessions(): void{
        Notification::fake();$u=$this->owner();
        config(['session.driver'=>'database']);
        $this->post('/forgot-password',$this->challenge('/forgot-password')+['email'=>$u->email])->assertRedirect();
        Notification::assertSentTo($u,ResetPassword::class);
        $token=Password::createToken($u);
        \Illuminate\Support\Facades\DB::table('sessions')->insert(['id'=>'old-session','user_id'=>$u->id,'payload'=>'old','last_activity'=>now()->timestamp]);
        $payload=['email'=>$u->email,'token'=>$token,'password'=>'new-secure-password-123','password_confirmation'=>'new-secure-password-123'];
        $this->post('/reset-password',$this->challenge('/reset-password/'.$token)+$payload)->assertRedirect(route('login'));
        $this->assertTrue(Hash::check($payload['password'],$u->fresh()->password));
        $this->assertDatabaseMissing('sessions',['id'=>'old-session']);
        $this->post('/reset-password',$this->challenge('/reset-password/'.$token)+$payload)->assertSessionHasErrors('email');
    }
}
