<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\BusinessGoal;
use App\Models\ToolConnection;
use App\Portal\EntityMapping;
class DecisionEngineTest extends TestCase {
    use RefreshDatabase;
    private function user(string $slug,string $role='owner'): User {
        $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
        $u=new User(['name'=>$slug,'email'=>$slug.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_prioritizes_actual_goal_gap_and_preserves_scope(): void {
        Http::fake();$a=$this->user('a');$b=$this->user('b');$viewer=$this->user('v','viewer');
        $project=DB::table('projects')->insertGetId(['organization_id'=>$a->organization_id,'name'=>'Local project','status'=>'active']);
        DB::table('tasks')->insert(['project_id'=>$project,'assigned_to'=>$a->id,'assigned_by'=>$a->id,'title'=>'Late task','status'=>'pending','due_date'=>now()->utc()->subDays(2)->toDateString()]);
        BusinessGoal::create(['organization_id'=>$a->organization_id,'created_by'=>$a->id,'title'=>'Clear overdue work','metric'=>'overdue_tasks','direction'=>'at_most','target'=>0,'due_date'=>now()->utc()->subDay()->toDateString(),'status'=>'active']);
        BusinessGoal::create(['organization_id'=>$b->organization_id,'created_by'=>$b->id,'title'=>'Foreign private goal','metric'=>'overdue_tasks','direction'=>'at_most','target'=>0,'due_date'=>now()->utc()->subDay()->toDateString(),'status'=>'active']);
        $c=ToolConnection::create(['organization_id'=>$a->organization_id,'driver'=>'github','resource'=>'local/repo','credential'=>'private-credential']);
        $mapping=app(EntityMapping::class);$id=$mapping->create($a,['name'=>'Local entity','type'=>'service']);
        $mapping->link($a,$id,['record_type'=>'connection','record_id'=>$c->id,'relationship'=>'related_to']);
        $c->delete();
        $this->actingAs($a)->get('/decisions')->assertOk()->assertSee('Late task')->assertSee('Clear overdue work')->assertSee('Local entity')->assertDontSee('Foreign private goal')->assertDontSee('private-credential')
            ->assertViewHas('analysis',fn($x)=>$x['items'][0]['key']==='evidence:overdue_tasks'&&$x['items'][0]['priority']===0&&count($x['items'])===2);
        $this->assertDatabaseCount('business_decisions',0);
        $this->assertDatabaseCount('business_goal_observations',0);
        $this->actingAs($b)->get('/decisions')->assertOk()->assertDontSee('Late task')->assertDontSee('Local entity');
        $this->actingAs($viewer)->get('/decisions')->assertForbidden();
        Http::assertNothingSent();
    }
    public function test_entity_batch_is_bounded_and_unknown_is_not_success(): void {
        $u=$this->user('a');
        BusinessGoal::create(['organization_id'=>$u->organization_id,'created_by'=>$u->id,'title'=>'Verify activity','metric'=>'observed_events','direction'=>'at_least','target'=>10,'due_date'=>now()->utc()->addDay()->toDateString(),'status'=>'active']);
        for($i=0;$i<11;$i++){app(EntityMapping::class)->create($u,['name'=>'Entity '.$i,'type'=>'process']);}
        $this->actingAs($u)->get('/decisions')->assertOk()->assertSee('Verify goal measurement')->assertViewHas('analysis',fn($x)=>$x['entities_scanned']===10&&$x['entity_count']===11&&$x['items'][0]['priority']===1);
        $this->get('/decisions?entity_page=2')->assertOk()->assertViewHas('analysis',fn($x)=>$x['entities_scanned']===1);
    }
}
