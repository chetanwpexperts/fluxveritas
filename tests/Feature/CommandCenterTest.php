<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\SyncRun;
use App\Models\IntegrationEvent;
class CommandCenterTest extends TestCase {
    use RefreshDatabase;
    private function user(Organization $org,string $role,string $email): User{
        $u=new User(['name'=>$email,'email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_command_center_is_scoped_and_latest_run_is_authoritative(): void{
        $a=Organization::create(['name'=>'A','slug'=>'a']);$b=Organization::create(['name'=>'B','slug'=>'b']);
        $owner=$this->user($a,'owner','a@example.com');$viewer=$this->user($a,'viewer','v@example.com');
        $other=$this->user($b,'owner','b@example.com');
        foreach([[$a,'a/repo'],[$b,'private/foreign']] as [$org,$resource]){
            $c=ToolConnection::create(['organization_id'=>$org->id,'driver'=>'github','resource'=>$resource,'credential'=>'secret-credential']);
            SyncRun::create(['tool_connection_id'=>$c->id,'status'=>'failed']);
            IntegrationEvent::create(['tool_connection_id'=>$c->id,'external_id'=>'demo','kind'=>'commit','occurred_at'=>now()->utc(),'metadata'=>[]]);
        }
        $this->actingAs($owner)->get('/dashboard')->assertOk()->assertSee('Business command center')->assertSee('a/repo')->assertDontSee('private/foreign')->assertDontSee('secret-credential')->assertViewHas('command',fn($x)=>$x['operations']['failed_syncs']===1&&$x['activity']['total']===1&&count($x['activity']['trend'])===7);
        $c=ToolConnection::where('organization_id',$a->id)->firstOrFail();
        SyncRun::create(['tool_connection_id'=>$c->id,'status'=>'succeeded']);
        $this->get('/dashboard')->assertViewHas('command',fn($x)=>$x['operations']['failed_syncs']===0);
        $this->actingAs($viewer)->get('/dashboard')->assertOk()->assertDontSee('Latest failed synchronizations')->assertDontSee('Pending workflow decisions')->assertViewHas('command',fn($x)=>$x['operations']===null&&$x['activity']['total']===1);
        $this->actingAs($other)->get('/dashboard')->assertOk()->assertSee('private/foreign')->assertDontSee('a/repo');
    }
    public function test_project_attention_respects_assignment_and_archival(): void{
        $org=Organization::create(['name'=>'A','slug'=>'a']);
        $owner=$this->user($org,'owner','a@example.com');$member=$this->user($org,'member','m@example.com');
        $this->actingAs($owner)->post('/projects',['name'=>'Project'])->assertRedirect();
        $id=DB::table('projects')->value('id');
        $this->post('/projects/'.$id.'/members',['user_id'=>$member->id,'add'=>1])->assertRedirect();
        $this->post('/projects/'.$id.'/tasks',['title'=>'Overdue example','assigned_to'=>$member->id,'due_date'=>now()->utc()->subDay()->toDateString()])->assertRedirect();
        $this->actingAs($member)->get('/dashboard')->assertOk()->assertSee('Overdue example')->assertViewHas('command',fn($x)=>$x['overdue_tasks']===1);
        DB::table('projects')->where('id',$id)->update(['status'=>'archived']);
        $this->get('/dashboard')->assertOk()->assertDontSee('Overdue example')->assertViewHas('command',fn($x)=>$x['overdue_tasks']===0);
    }
}
