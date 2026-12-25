<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Models\Organization;
use App\Models\User;
class ProjectWorkspaceTest extends TestCase {
    use RefreshDatabase;
    private function user(Organization $org,string $role,string $email): User{
        $u=new User(['name'=>$email,'email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_project_scope_and_task_permissions(): void{
        $a=Organization::create(['name'=>'A','slug'=>'a']);$b=Organization::create(['name'=>'B','slug'=>'b']);
        $owner=$this->user($a,'owner','owner@example.com');$member=$this->user($a,'member','member@example.com');
        $viewer=$this->user($a,'viewer','viewer@example.com');$outsider=$this->user($b,'owner','other@example.com');
        $this->actingAs($owner)->post('/projects/teams',['name'=>'Engineering','department'=>'Technology'])->assertRedirect();
        $team=DB::table('teams')->first();
        $this->post('/projects/teams/'.$team->id.'/members',['user_id'=>$outsider->id,'add'=>1])->assertUnprocessable();
        $this->post('/projects/teams/'.$team->id.'/members',['user_id'=>$member->id,'add'=>1])->assertRedirect();
        $this->post('/projects',['name'=>'Private project','team_id'=>$team->id])->assertRedirect();
        $project=DB::table('projects')->first();$id=$project->id;
        $this->actingAs($member)->get('/projects/'.$id)->assertNotFound();
        $this->actingAs($outsider)->get('/projects/'.$id)->assertNotFound();
        $this->actingAs($owner)->post('/projects/'.$id.'/members',['user_id'=>$outsider->id,'add'=>1])->assertUnprocessable();
        foreach([$member,$viewer] as $u){$this->post('/projects/'.$id.'/members',['user_id'=>$u->id,'add'=>1])->assertRedirect();}
        $this->post('/projects/'.$id.'/tasks',['title'=>'Task','assigned_to'=>$viewer->id])->assertUnprocessable();
        $this->post('/projects/'.$id.'/tasks',['title'=>'Task','assigned_to'=>$member->id])->assertRedirect();
        $task=DB::table('tasks')->first();
        $this->post('/projects/'.$id.'/members',['user_id'=>$member->id,'add'=>0])->assertConflict();
        $this->actingAs($viewer)->get('/projects/'.$id)->assertOk()->assertSee('Private project');
        $this->post('/projects/'.$id.'/tasks/'.$task->id.'/status',['status'=>'completed'])->assertForbidden();
        $this->actingAs($member)->post('/projects/'.$id.'/tasks/'.$task->id.'/status',['status'=>'completed'])->assertRedirect();
        $this->assertDatabaseHas('tasks',['id'=>$task->id,'status'=>'completed']);
        $this->actingAs($owner)->post('/projects/'.$id.'/members',['user_id'=>$member->id,'add'=>0])->assertRedirect();
        $this->actingAs($member)->get('/projects/'.$id)->assertNotFound();
        $this->post('/projects',['name'=>'Unauthorized'])->assertForbidden();
    }
    public function test_creator_can_assign_task_immediately_and_sees_assignee_name(): void{
        $org=Organization::create(['name'=>'C','slug'=>'c']);
        $owner=$this->user($org,'owner','creator@example.com');$other=$this->user($org,'member','other-member@example.com');
        $this->actingAs($owner)->post('/projects',['name'=>'Fresh project'])->assertRedirect();
        $id=DB::table('projects')->value('id');
        $this->assertDatabaseHas('project_members',['project_id'=>$id,'user_id'=>$owner->id]);
        $this->assertDatabaseMissing('project_members',['project_id'=>$id,'user_id'=>$other->id]);
        $this->post('/projects/'.$id.'/tasks',['title'=>'First task','assigned_to'=>$owner->id,'due_date'=>'2026-12-24'])->assertRedirect();
        $this->assertDatabaseHas('tasks',['project_id'=>$id,'title'=>'First task','assigned_to'=>$owner->id]);
        $this->get('/projects/'.$id)->assertOk()->assertSee('Assignee: creator@example.com')->assertDontSee('Assignee #');
    }
}
