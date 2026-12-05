<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
class ProjectLifecycleTest extends TestCase {
    use RefreshDatabase;
    private function user(Organization $org,string $role,string $email): User{
        $u=new User(['name'=>$email,'email'=>$email,'password'=>'secure-password-123']);$u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_lifecycle_comments_and_mapping_are_scoped(): void{
        $a=Organization::create(['name'=>'A','slug'=>'a']);$b=Organization::create(['name'=>'B','slug'=>'b']);
        $owner=$this->user($a,'owner','owner@example.com');$member=$this->user($a,'member','member@example.com');$viewer=$this->user($a,'viewer','viewer@example.com');$other=$this->user($b,'owner','other@example.com');
        $this->actingAs($owner)->post('/projects',['name'=>'Project'])->assertRedirect();
        $id=DB::table('projects')->value('id');
        foreach([$owner,$member,$viewer] as $u){$this->post("/projects/$id/members",['user_id'=>$u->id,'add'=>1])->assertRedirect();}
        $this->post("/projects/$id/tasks",['title'=>'Task','assigned_to'=>$member->id])->assertRedirect();
        $task=DB::table('tasks')->value('id');
        $this->post("/projects/$id/update",['name'=>'Updated'])->assertRedirect();
        $edit=['title'=>'Updated task','assigned_to'=>$owner->id,'priority'=>'urgent','due_date'=>'2027-01-01'];
        $this->post("/projects/$id/tasks/$task/update",array_replace($edit,['assigned_to'=>$other->id]))->assertUnprocessable();
        $this->post("/projects/$id/tasks/$task/update",$edit)->assertRedirect();
        $this->assertDatabaseHas('tasks',['id'=>$task,'priority'=>'urgent','assigned_to'=>$owner->id]);
        $c=ToolConnection::create(['organization_id'=>$a->id,'driver'=>'github','resource'=>'private/project','credential'=>'secret']);
        $foreign=ToolConnection::create(['organization_id'=>$b->id,'driver'=>'github','resource'=>'foreign/project','credential'=>'secret']);
        $this->post("/projects/$id/integrations",['connection_id'=>$foreign->id,'add'=>1])->assertUnprocessable();
        $this->post("/projects/$id/integrations",['connection_id'=>$c->id,'add'=>1])->assertRedirect();
        $this->actingAs($member)->post("/projects/$id/tasks/$task/comments",['body'=>'A project comment'])->assertRedirect();
        $this->get("/projects/$id")->assertOk()->assertSee('A project comment')->assertDontSee('private/project');
        $this->actingAs($viewer)->post("/projects/$id/tasks/$task/comments",['body'=>'No'])->assertForbidden();
        $this->actingAs($other)->get("/projects/$id")->assertNotFound();
        $this->actingAs($owner)->post("/projects/$id/archive",['archived'=>1])->assertRedirect();
        $this->post("/projects/$id/tasks/$task/update",$edit)->assertConflict();
        $this->post("/projects/$id/tasks/$task/comments",['body'=>'No'])->assertConflict();
        $this->post("/projects/$id/archive",['archived'=>0])->assertRedirect();
        $this->get("/projects/$id")->assertOk()->assertSee('private/project');
        $c->delete();$this->assertDatabaseCount('project_integrations',0);
    }
}
