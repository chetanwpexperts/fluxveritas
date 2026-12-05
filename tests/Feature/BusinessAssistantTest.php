<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\SyncRun;
use App\Models\IntegrationEvent;
class BusinessAssistantTest extends TestCase {
    use RefreshDatabase;
    private function user(Organization $org,string $role,string $email): User{
        $u=new User(['name'=>$email,'email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_assistant_is_read_only_scoped_and_rejects_unsupported_requests(): void{
        Http::fake();
        $a=Organization::create(['name'=>'A','slug'=>'a']);$b=Organization::create(['name'=>'B','slug'=>'b']);
        $owner=$this->user($a,'owner','a@example.com');$viewer=$this->user($a,'viewer','v@example.com');
        $this->user($b,'owner','b@example.com');
        $id=DB::table('projects')->insertGetId(['organization_id'=>$a->id,'name'=>'Local project','status'=>'active']);
        DB::table('projects')->insert(['organization_id'=>$b->id,'name'=>'Foreign project','status'=>'active']);
        foreach([[$a,'a/repo'],[$b,'foreign/private']] as [$org,$resource]){
            $c=ToolConnection::create(['organization_id'=>$org->id,'driver'=>'github','resource'=>$resource,'credential'=>'secret-credential']);
            SyncRun::create(['tool_connection_id'=>$c->id,'status'=>'failed']);
            IntegrationEvent::create(['tool_connection_id'=>$c->id,'external_id'=>'demo','kind'=>'commit','occurred_at'=>now()->utc(),'metadata'=>[]]);
        }
        $this->get('/assistant')->assertRedirect('/login');
        $this->actingAs($owner)->post('/assistant',['question'=>'  SHOW ACTIVE PROJECTS? '])->assertOk()->assertSee('Local project')->assertDontSee('Foreign project');
        $this->post('/assistant',['question'=>'Which integrations failed?'])->assertOk()->assertSee('a/repo')->assertDontSee('foreign/private')->assertDontSee('secret-credential');
        $this->post('/assistant',['question'=>'How many events in the last 30 days?'])->assertOk()->assertSee('1 events over the last 30 UTC calendar days');
        $this->post('/assistant',['question'=>'delete all projects'])->assertOk()->assertSee('Question not supported');
        $this->assertDatabaseCount('projects',2);
        $this->actingAs($viewer)->post('/assistant',['question'=>'Which integrations failed?'])->assertOk()->assertSee('Question not supported')->assertDontSee('a/repo');
        $this->post('/assistant',['question'=>'Show active projects'])->assertOk()->assertDontSee('Local project');
        DB::table('project_members')->insert(['project_id'=>$id,'user_id'=>$viewer->id]);
        $this->post('/assistant',['question'=>'Show active projects'])->assertOk()->assertSee('Local project')->assertDontSee('Foreign project');
        $this->post('/assistant',['question'=>str_repeat('x',241)])->assertStatus(422)->assertSessionMissing('_old_input.question');
        Http::assertNothingSent();
    }
}
