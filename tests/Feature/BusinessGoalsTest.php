<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\BusinessGoal;
use App\Models\BusinessGoalObservation;
use App\Models\ToolConnection;
use App\Models\SyncRun;
class BusinessGoalsTest extends TestCase {
    use RefreshDatabase;
    private function user(Organization $org,string $role,string $email): User{
        $u=new User(['name'=>$email,'email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    private function data(string $metric='overdue_tasks'): array{return ['title'=>'Improve operations','metric'=>$metric,'target'=>0,'due_date'=>now()->utc()->toDateString()];}
    public function test_goal_baseline_progress_deadline_and_tenant_scope(): void{
        $this->freezeTime();Http::fake();
        $a=Organization::create(['name'=>'A','slug'=>'a']);$b=Organization::create(['name'=>'B','slug'=>'b']);
        $owner=$this->user($a,'owner','a@example.com');$foreign=$this->user($b,'owner','b@example.com');$viewer=$this->user($a,'viewer','v@example.com');
        $this->actingAs($owner)->post('/goals',$this->data()+['organization_id'=>$b->id,'observed_value'=>99,'direction'=>'at_least'])->assertRedirect();
        $goal=BusinessGoal::firstOrFail();
        $this->assertEquals($a->id,$goal->organization_id);
        $this->assertSame('at_most',$goal->direction);
        $this->assertNull(BusinessGoalObservation::firstOrFail()->observed_value);
        $this->get('/goals')->assertOk()->assertSee('Improve operations')->assertSee('Unknown');
        $this->post('/goals/'.$goal->id.'/observe')->assertStatus(429);
        $this->post('/projects',['name'=>'Project'])->assertRedirect();
        $id=DB::table('projects')->value('id');
        $this->post('/projects/'.$id.'/members',['user_id'=>$owner->id,'add'=>1])->assertRedirect();
        $this->post('/projects/'.$id.'/tasks',['title'=>'Overdue task','assigned_to'=>$owner->id,'due_date'=>now()->utc()->subDay()->toDateString()])->assertRedirect();
        $this->travel(1)->days();
        $this->post('/goals/'.$goal->id.'/observe')->assertRedirect();
        $last=BusinessGoalObservation::orderByDesc('id')->firstOrFail();
        $this->assertSame(1,$last->observed_value);$this->assertSame('past_due',$last->assessment);
        DB::table('tasks')->update(['status'=>'completed']);
        $this->travelTo(now()->addMinutes(2));
        $this->post('/goals/'.$goal->id.'/observe')->assertRedirect();
        $this->assertSame('target_met',BusinessGoalObservation::orderByDesc('id')->firstOrFail()->assessment);
        $this->get('/goals/'.$goal->id)->assertOk()->assertSee('target met');
        $this->actingAs($foreign)->get('/goals/'.$goal->id)->assertNotFound();
        $this->post('/goals/'.$goal->id.'/observe')->assertNotFound();
        $this->actingAs($viewer)->get('/goals')->assertForbidden();
        $this->actingAs($owner)->post('/goals/'.$goal->id.'/archive')->assertRedirect();
        $this->post('/goals/'.$goal->id.'/observe')->assertStatus(409);
        $this->assertDatabaseCount('business_goal_observations',3);
        Http::assertNothingSent();
    }
    public function test_incomplete_sync_coverage_does_not_report_target_met(): void{
        $org=Organization::create(['name'=>'A','slug'=>'a']);$owner=$this->user($org,'owner','a@example.com');
        $c=ToolConnection::create(['organization_id'=>$org->id,'driver'=>'github','resource'=>'a/repo','credential'=>'secret']);
        SyncRun::create(['tool_connection_id'=>$c->id,'status'=>'queued']);
        $this->actingAs($owner)->post('/goals',$this->data('failed_syncs'))->assertRedirect();
        $point=BusinessGoalObservation::firstOrFail();
        $this->assertSame(0,$point->observed_value);$this->assertSame('partial_source',$point->coverage);$this->assertSame('unverified_target',$point->assessment);
    }
    public function test_assessment_labels_are_human_readable(): void {
        $this->assertSame('not met yet',\App\Portal\BusinessGoals::assessmentLabel('below_target'));
        $this->assertSame('target met',\App\Portal\BusinessGoals::assessmentLabel('target_met'));
        $this->assertSame('past due',\App\Portal\BusinessGoals::assessmentLabel('past_due'));
        $this->assertSame('unknown',\App\Portal\BusinessGoals::assessmentLabel(null));
    }
}
