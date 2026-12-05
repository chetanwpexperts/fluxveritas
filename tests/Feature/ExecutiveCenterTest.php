<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\BusinessGoal;
use App\Models\BusinessDecision;
use App\Models\BusinessDecisionReview;
use App\Portal\BusinessMemory;
class ExecutiveCenterTest extends TestCase {
    use RefreshDatabase;
    private function user(string $slug,string $role='owner'): User {
        $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
        $u=new User(['name'=>$slug,'email'=>$slug.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_connected_brief_uses_actual_scoped_records_and_review_history(): void {
        Http::fake();$u=$this->user('a');$other=$this->user('b');$viewer=$this->user('v','viewer');
        $project=DB::table('projects')->insertGetId(['organization_id'=>$u->organization_id,'name'=>'Local project','status'=>'active']);
        DB::table('tasks')->insert(['project_id'=>$project,'assigned_to'=>$u->id,'assigned_by'=>$u->id,'title'=>'Local late task','status'=>'pending','due_date'=>now()->utc()->subDay()->toDateString()]);
        foreach([[$u,'Local target'],[$other,'Foreign target']] as [$owner,$title]){
            BusinessGoal::create(['organization_id'=>$owner->organization_id,'created_by'=>$owner->id,'title'=>$title,'metric'=>'overdue_tasks','direction'=>'at_most','target'=>0,'due_date'=>now()->utc()->subDay()->toDateString(),'status'=>'active']);
        }
        $memory=app(BusinessMemory::class);
        $data=['title'=>'Local review due','rationale'=>'Check blockers','intended_outcome'=>'Clear backlog','review_due_date'=>now()->utc()->toDateString(),'finding_key'=>'overdue_tasks'];
        $memory->create($u,$data);
        $reviewed=$memory->create($u,array_replace($data,['title'=>'Prior decision']));
        $memory->review($u,$reviewed->id,['outcome'=>'partial','notes'=>'Still investigating']);
        $this->actingAs($u)->get('/executive')->assertOk()->assertSee('Executive command center')->assertSee('Local target')->assertSee('Local review due')->assertSee('Local late task')->assertDontSee('Foreign target')
            ->assertHeader('Cache-Control','no-store, private')
            ->assertViewHas('brief',fn($b)=>$b['goal_statuses']['past_due']===1&&$b['open_decisions']===1&&$b['reviews_due']===1&&$b['outcomes']['partial']===1&&$b['modeled_goals']===0&&$b['risk']['counts'][0]===1);
        $this->assertDatabaseCount('business_goal_observations',0);
        $this->assertDatabaseCount('business_decisions',2);
        $this->actingAs($other)->get('/executive')->assertOk()->assertDontSee('Local target')->assertDontSee('Local review due')->assertViewHas('brief',fn($b)=>$b['open_decisions']===0&&$b['outcomes']['partial']===0&&$b['goal_statuses']['unknown']===1);
        $this->actingAs($viewer)->get('/executive')->assertForbidden();
        Http::assertNothingSent();
    }
    public function test_empty_workspace_is_not_reported_as_healthy(): void {
        $u=$this->user('a');
        $this->actingAs($u)->get('/executive')->assertOk()->assertSee('This does not establish business health')->assertSee('No active goals')
            ->assertViewHas('brief',fn($b)=>$b['modeled_goals']===0&&$b['risk']['anomalies']===0&&$b['goals']===[]);
    }
}
