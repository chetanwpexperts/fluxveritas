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
use App\Portal\BusinessRisk;
class BusinessRiskTest extends TestCase {
    use RefreshDatabase;
    private function user(string $slug,string $role='owner'): User {
        $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
        $u=new User(['name'=>$slug,'email'=>$slug.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    private function goal(User $u,string $title): BusinessGoal {
        return BusinessGoal::create(['organization_id'=>$u->organization_id,'created_by'=>$u->id,'title'=>$title,'metric'=>'overdue_tasks','direction'=>'at_most','target'=>0,'due_date'=>now()->utc()->addDay()->toDateString(),'status'=>'active']);
    }
    private function observation(BusinessGoal $g,int $days,int $value,string $coverage='observed_records',int $hour=1): void {
        BusinessGoalObservation::create(['business_goal_id'=>$g->id,'recorded_by'=>$g->created_by,'observed_value'=>$value,'assessment'=>'below_target','coverage'=>$coverage,'captured_at'=>now()->utc()->startOfDay()->subDays($days)->addHours($hour)]);
    }
    public function test_model_uses_distinct_prior_days_and_isolates_organizations(): void {
        $this->freezeTime();Http::fake();$u=$this->user('a');$other=$this->user('b');$viewer=$this->user('v','viewer');
        $g=$this->goal($u,'Local goal');$foreign=$this->goal($other,'Foreign goal');
        $project=DB::table('projects')->insertGetId(['organization_id'=>$u->organization_id,'name'=>'Local','status'=>'active']);
        for($i=0;$i<6;$i++){DB::table('tasks')->insert(['project_id'=>$project,'assigned_to'=>$u->id,'assigned_by'=>$u->id,'title'=>'Late '.$i,'status'=>'pending','due_date'=>now()->utc()->subDay()->toDateString()]);}
        for($day=1;$day<=14;$day++){$this->observation($g,$day,2);$this->observation($foreign,$day,100);}
        $this->observation($g,1,100,'observed_records',0);
        $this->observation($g,0,100);
        $this->observation($g,61,100);
        $this->actingAs($u)->get('/risk')->assertOk()->assertSee('Adverse anomaly — review')->assertDontSee('Foreign goal')
            ->assertViewHas('risk',fn($r)=>$r['anomalies']===1&&$r['signals'][0]['samples']===14&&$r['signals'][0]['model']['center']===2.0);
        $this->observation($g,1,2,'partial_source',2);
        $r=app(BusinessRisk::class)->analyze($u);
        $this->assertSame(13,$r['signals'][0]['samples']);
        $this->assertSame('insufficient_history',$r['signals'][0]['status']);
        $this->actingAs($other)->get('/risk')->assertOk()->assertDontSee('Local goal')->assertSee('Insufficient current source coverage');
        $this->actingAs($viewer)->get('/risk')->assertForbidden();
        Http::assertNothingSent();
    }
}
