<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\Organization;
use App\Models\User;
use App\Models\MemberInvitation;
use Illuminate\Support\Facades\Auth;
class MembershipTest extends TestCase {
    use RefreshDatabase;
    private function owner(string $email): User {
        $org=Organization::create(['name'=>$email,'slug'=>$email]);
        $u=new User(['name'=>'Owner','email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();return $u;
    }
    public function test_invitation_single_use_and_member_permissions(): void {
        $a=$this->owner('a@example.com');$b=$this->owner('b@example.com');
        $this->actingAs($a)->post('/members/invite',['email'=>'new@example.com','role'=>'owner'])->assertSessionHasErrors('role');
        $response=$this->post('/members/invite',['email'=>'new@example.com','role'=>'admin'])->assertOk();
        $token=$response->viewData('token');$invite=MemberInvitation::firstOrFail();
        $this->assertSame(hash('sha256',$token),$invite->token_hash);
        $this->actingAs($b)->post('/members/invitations/'.$invite->id.'/revoke')->assertNotFound();
        Auth::logout();
        $payload=['token'=>$token,'name'=>'New admin','password'=>'secure-password-123','password_confirmation'=>'secure-password-123','role'=>'owner','organization_id'=>$b->organization_id];
        $this->post('/join',$this->challenge('/join')+$payload)->assertRedirect(route('dashboard'));
        $member=User::where('email','new@example.com')->firstOrFail();
        $this->assertSame('admin',$member->role);$this->assertEquals($a->organization_id,$member->organization_id);
        $this->actingAs($member)->get('/members')->assertOk();
        $this->get('/intelligence')->assertOk();
        $this->get('/settings/ai')->assertForbidden();
        $this->get('/mcp')->assertForbidden();
        $this->post('/members/'.$a->id.'/update',['role'=>'viewer','active'=>0])->assertForbidden();
        $this->post('/members/invite',['email'=>'escalate@example.com','role'=>'admin'])->assertForbidden();
        $this->actingAs($a)->post('/members/'.$member->id.'/update',['role'=>'viewer','active'=>0])->assertRedirect();
        $this->actingAs($member->fresh())->get('/dashboard')->assertForbidden();
        Auth::logout();
        $this->post('/join',$this->challenge('/join')+$payload)->assertUnprocessable();
        $this->assertDatabaseCount('membership_audits',3);
    }
}
