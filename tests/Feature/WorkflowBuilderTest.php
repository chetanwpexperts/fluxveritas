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
class WorkflowBuilderTest extends TestCase {
    use RefreshDatabase;
    private function user(string $slug,string $role='owner'): User {
        $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
        $u=new User(['name'=>$slug,'email'=>$slug.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_visual_workflow_saves_real_approved_execution_and_is_scoped(): void {
        Http::fake();
        $a=$this->user('a');$b=$this->user('b');
        $this->actingAs($a)->get('/workflows/builder')->assertOk()->assertSee('Create a trigger first');
        $this->post('/rules',['name'=>'Private trigger','condition'=>'event_below','window_hours'=>24,'threshold'=>1])->assertRedirect();
        $rule=BusinessRule::firstOrFail();
        $this->get('/workflows/builder')->assertOk()->assertSee('Private trigger')->assertSee('workflow-builder.js');
        $data=['visual_builder'=>1,'name'=>'Private workflow','business_rule_id'=>$rule->id,'action'=>'create_review_item','requires_approval'=>1];
        $this->post('/workflows',$data)->assertRedirect();
        $w=Workflow::firstOrFail();
        $this->get('/workflows/'.$w->id.'/diagram')->assertOk()->assertSee('Owner approval required')->assertSee('Private trigger');
        $this->assertDatabaseCount('workflow_runs',0);
        $this->actingAs($b)->get('/workflows/builder')->assertOk()->assertDontSee('Private trigger');
        $this->get('/workflows/'.$w->id.'/diagram')->assertNotFound();
        $this->post('/workflows',$data)->assertNotFound();
        $this->actingAs($a);
        app(RuleEngine::class)->evaluate($a->organization_id,$rule->id);
        $run=WorkflowRun::where('workflow_id',$w->id)->firstOrFail();
        $this->assertSame('awaiting_approval',$run->status);
        $this->assertSame(0,app(WorkflowEngine::class)->tick());
        $this->post('/workflows/runs/'.$run->id.'/decide',['approve'=>1])->assertRedirect();
        $this->assertSame(1,app(WorkflowEngine::class)->tick());
        $this->assertDatabaseCount('workflow_review_items',1);
        Http::assertNothingSent();
    }
    public function test_builder_rejects_unsupported_actions_and_viewers(): void {
        $a=$this->user('a');
        $this->actingAs($a)->post('/rules',['name'=>'Rule','condition'=>'event_below','window_hours'=>24,'threshold'=>1]);
        $this->post('/workflows',['visual_builder'=>1,'name'=>'Bad','business_rule_id'=>BusinessRule::firstOrFail()->id,'action'=>'send_external','requires_approval'=>0])->assertSessionHasErrors('action');
        $this->assertDatabaseCount('workflows',0);
        $this->actingAs($this->user('viewer','viewer'))->get('/workflows/builder')->assertForbidden();
    }
}
