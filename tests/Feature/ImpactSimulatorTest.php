<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\BusinessGoal;
use App\Portal\ImpactSimulator;
class ImpactSimulatorTest extends TestCase {
    use RefreshDatabase;
    private function owner(string $slug,string $role='owner'): User {
        $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
        $u=new User(['name'=>$slug,'email'=>$slug.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    private function goal(User $u,string $metric,string $direction,int $target): BusinessGoal {
        return BusinessGoal::create(['organization_id'=>$u->organization_id,'created_by'=>$u->id,'title'=>'Operational goal','metric'=>$metric,'direction'=>$direction,'target'=>$target,'due_date'=>now()->utc()->addDay()->toDateString(),'status'=>'active']);
    }
    private function input(): array {
        return ['currency'=>'USD','scenarios'=>[
            ['name'=>'Option A','low'=>-2,'expected'=>1,'high'=>5,'cost_minor'=>10000,'benefit_minor'=>25000,'hours'=>4],
            ['name'=>'Option B','low'=>0,'expected'=>2,'high'=>3,'cost_minor'=>20000,'benefit_minor'=>10000,'hours'=>8],
        ]];
    }
    public function test_comparison_uses_real_baseline_and_keeps_assumptions_separate(): void {
        Http::fake();$u=$this->owner('a');$other=$this->owner('b');$viewer=$this->owner('v','viewer');
        $g=$this->goal($u,'overdue_tasks','at_most',0);
        $this->actingAs($u)->post('/simulation/'.$g->id,$this->input())->assertOk()->assertViewHas('results',fn($r)=>$r[0]['cases']['expected']['projected']===null);
        $project=DB::table('projects')->insertGetId(['organization_id'=>$u->organization_id,'name'=>'Local','status'=>'active']);
        DB::table('tasks')->insert(['project_id'=>$project,'assigned_to'=>$u->id,'assigned_by'=>$u->id,'title'=>'Late','status'=>'pending','due_date'=>now()->utc()->subDay()->toDateString()]);
        $this->post('/simulation/'.$g->id,$this->input()+['observed_value'=>999])->assertOk()->assertViewHas('results',fn($r)=>$r[0]['cases']['low']['projected']===3&&$r[0]['cases']['expected']['gap']===0&&$r[0]['cases']['high']['clamped']&&$r[0]['net_minor']===15000&&$r[1]['net_minor']===-10000);
        $this->assertDatabaseCount('business_goal_observations',0);
        $bad=$this->input();$bad['scenarios'][0]['low']=10;
        $this->post('/simulation/'.$g->id,$bad)->assertSessionHasErrors('scenarios.0.expected');
        $this->actingAs($other)->get('/simulation/'.$g->id)->assertNotFound();
        $this->post('/simulation/'.$g->id,$this->input())->assertNotFound();
        $this->actingAs($viewer)->get('/simulation')->assertForbidden();
        $this->actingAs($u);$g->update(['status'=>'archived']);
        $this->get('/simulation/'.$g->id)->assertStatus(409);
        Http::assertNothingSent();
    }
    public function test_increasing_goal_gap_and_negative_improvement(): void {
        $u=$this->owner('a');$g=$this->goal($u,'completed_tasks','at_least',10);
        DB::table('projects')->insert(['organization_id'=>$u->organization_id,'name'=>'Local','status'=>'active']);
        $result=app(ImpactSimulator::class)->compare($u,$g->id,$this->input()['scenarios']);
        $this->assertSame(0,$result['measurement']['observed_value']);
        $this->assertSame(0,$result['results'][0]['cases']['low']['projected']);
        $this->assertSame(9,$result['results'][0]['cases']['expected']['gap']);
        $this->assertSame(5,$result['results'][0]['cases']['high']['gap']);
    }
}
