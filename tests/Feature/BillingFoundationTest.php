<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Models\Organization;
use App\Models\User;
use App\Portal\ResourceLimits;
use App\Portal\PlanCatalog;
class BillingFoundationTest extends TestCase {
    use RefreshDatabase;
    private function user(string $slug,string $role='owner'): User{
        $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
        $u=new User(['name'=>$slug,'email'=>$slug.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_operator_plan_assignment_and_effective_caps(): void{
        $a=$this->user('a');$b=$this->user('b');
        $this->artisan('portal:assign-plan',['organization'=>$a->organization_id,'plan'=>'team'])->assertExitCode(0);
        $this->assertSame('free',PlanCatalog::plan($a->organization_id));
        $this->artisan('portal:assign-plan',['organization'=>$a->organization_id,'plan'=>'team','--apply'=>true])->assertExitCode(0);
        $this->assertSame('team',PlanCatalog::plan($a->organization_id));
        $this->assertSame('free',PlanCatalog::plan($b->organization_id));
        $this->assertDatabaseCount('workspace_plan_changes',1);
        PlanCatalog::assign($a->organization_id,'team');
        $this->assertDatabaseCount('workspace_plan_changes',1);
        $this->assertSame(30,ResourceLimits::limit('connections',$a->organization_id));
        config(['portal_resources.connections'=>2]);
        $this->assertSame(2,ResourceLimits::limit('connections',$a->organization_id));
        $this->actingAs($a)->get('/billing')->assertOk()->assertSee('Team pilot')->assertSee('Online payment is not available yet')->assertSee('Every plan includes every feature')->assertSee('Pause all AI and automation with one switch')->assertViewHas('plan','team');
        $this->actingAs($b)->get('/billing')->assertOk()->assertViewHas('plan','free')->assertViewHas('changes',fn($c)=>$c->isEmpty());
        $this->actingAs($this->user('v','viewer'))->get('/billing')->assertForbidden();
    }
    public function test_plan_cap_blocks_new_connections_but_preserves_existing(): void{
        $a=$this->user('a');
        PlanCatalog::assign($a->organization_id,'team');
        $this->actingAs($a);
        for($i=0;$i<11;$i++){
            \App\Models\ToolConnection::create(['organization_id'=>$a->organization_id,'driver'=>'github','resource'=>'example/r'.$i,'credential'=>'secret']);
        }
        PlanCatalog::assign($a->organization_id,'free');
        $this->post('/integrations',['resource'=>'example/new','credential'=>'secret'])->assertStatus(429);
        $this->post('/integrations',['resource'=>'example/r0','credential'=>'replacement'])->assertRedirect();
        $this->assertDatabaseCount('tool_connections',11);
    }
}
