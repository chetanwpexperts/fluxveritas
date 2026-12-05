<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\BusinessRule;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\FluxAutomation\WorkflowEngine;
use App\FluxIntelligence\RuleEngine;
class AutomationTemplateTest extends TestCase {
    use RefreshDatabase;
    private function user(string $slug,string $role='owner'): User{
        $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
        $u=new User(['name'=>$slug,'email'=>$slug.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    private function data(): array {return ['name'=>'Review quiet repository','window_hours'=>48,'threshold'=>1,'confirm'=>1];}
    public function test_template_install_is_atomic_scoped_and_requires_approval(): void{
        Http::fake();
        $a=$this->user('a');$b=$this->user('b');
        $this->actingAs($a)->get('/workflows/templates')->assertOk()->assertSee('Integration failure review')->assertSee('Webhook volume review');
        $this->get('/workflows/templates/repository-idle')->assertOk()->assertSee('Owner approval required');
        $this->post('/workflows/templates/repository-idle',array_replace($this->data(),['confirm'=>0]))->assertSessionHasErrors('confirm');
        $this->assertDatabaseCount('business_rules',0);
        $this->post('/workflows/templates/repository-idle',$this->data()+['requires_approval'=>0,'action'=>'external_write','organization_id'=>$b->organization_id])->assertRedirect();
        $rule=BusinessRule::firstOrFail();$workflow=Workflow::firstOrFail();
        $this->assertEquals($a->organization_id,$rule->organization_id);
        $this->assertSame('event_below',$rule->condition);
        $this->assertTrue($workflow->requires_approval);
        $this->assertSame('create_review_item',$workflow->action);
        $this->assertDatabaseCount('workflow_runs',0);
        $this->post('/workflows/templates/repository-idle',$this->data())->assertStatus(422);
        $this->assertDatabaseCount('business_rules',1);
        app(RuleEngine::class)->evaluate($a->organization_id,$rule->id);
        $run=WorkflowRun::firstOrFail();
        $this->assertSame('awaiting_approval',$run->status);
        $this->assertSame(0,app(WorkflowEngine::class)->tick());
        $this->actingAs($b)->get('/workflows/'.$workflow->id.'/diagram')->assertNotFound();
        $this->post('/workflows/runs/'.$run->id.'/decide',['approve'=>1])->assertNotFound();
        $this->actingAs($a)->post('/workflows/runs/'.$run->id.'/decide',['approve'=>1])->assertRedirect();
        $this->assertSame(1,app(WorkflowEngine::class)->tick());
        $this->assertDatabaseCount('workflow_review_items',1);
        Http::assertNothingSent();
    }
    public function test_template_permissions_limits_and_unknown_keys(): void{
        $a=$this->user('a');
        $this->actingAs($a)->get('/workflows/templates/unknown')->assertNotFound();
        $this->post('/workflows/templates/sync-failure',array_replace($this->data(),['threshold'=>0]))->assertSessionHasErrors('threshold');
        for($i=0;$i<50;$i++){BusinessRule::create(['organization_id'=>$a->organization_id,'name'=>'Rule '.$i,'condition'=>'sync_failed','window_hours'=>24,'threshold'=>1,'enabled'=>false]);}
        $this->post('/workflows/templates/sync-failure',$this->data())->assertStatus(422);
        $this->assertDatabaseCount('workflows',0);
        $this->actingAs($this->user('v','viewer'))->get('/workflows/templates')->assertForbidden();
        $this->post('/workflows/templates/sync-failure',$this->data())->assertForbidden();
    }
}
