<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User;
use App\Models\Organization;
use App\Models\IntegrationConnection;
use Illuminate\Support\Facades\Http;
class PortalAuthTest extends TestCase
{
    use RefreshDatabase;
    private function owner(string $email): User
    {
        $org = Organization::create(['name'=>$email,'slug'=>str_replace('@','-', $email)]);
        $user = new User(['name'=>'Owner','email'=>$email,'password'=>'secure-password-123']);
        $user->organization_id=$org->id; $user->role='owner'; $user->is_active=true; $user->save();
        return $user;
    }
    public function test_registration_creates_own_workspace_and_ignores_supplied_role(): void
    {
        $this->post('/register',$this->challenge('/register')+['organization'=>'Example','name'=>'Owner','email'=>'owner@example.com','password'=>'secure-password-123','password_confirmation'=>'secure-password-123','role'=>'admin','organization_id'=>999])->assertRedirect('/dashboard');
        $user=User::where('email','owner@example.com')->firstOrFail();
        $this->assertSame('owner',$user->role);
        $this->assertNotEquals(999,$user->organization_id);
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertOk()->assertSee('Example');
    }
    public function test_guest_and_employee_cannot_manage_ai(): void
    {
        $this->get('/settings/ai')->assertRedirect('/login');
        $user=$this->owner('employee@example.com'); $user->role='employee'; $user->save();
        $this->actingAs($user)->get('/settings/ai')->assertForbidden();
        $this->post('/settings/ai',['provider'=>'openai','model'=>'example','credential'=>'secret'])->assertForbidden();
    }
    public function test_provider_isolation_and_no_automatic_ai_calls(): void
    {
        Http::fake();
        $a=$this->owner('a@example.com'); $b=$this->owner('b@example.com');
        $this->actingAs($a)->post('/settings/ai',['provider'=>'openai','model'=>'model-a','credential'=>'secret-a'])->assertRedirect();
        $this->actingAs($b)->get('/settings/ai')->assertOk()->assertDontSee('model-a')->assertDontSee('secret-a');
        $this->delete('/settings/ai/openai')->assertRedirect();
        $this->assertDatabaseHas('integration_connections',['organization_id'=>$a->organization_id,'provider'=>'openai']);
        $this->assertNotSame('secret-a',IntegrationConnection::firstOrFail()->getRawOriginal('credential'));
        Http::assertNothingSent();
    }
    public function test_disabled_user_cannot_access_workspace(): void
    {
        $user=$this->owner('disabled@example.com'); $user->is_active=false; $user->save();
        $this->actingAs($user)->get('/dashboard')->assertForbidden();
    }
}
