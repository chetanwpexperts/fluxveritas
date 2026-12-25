<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\BusinessRule;
use App\Models\WorkflowRun;
use App\FluxAutomation\WorkflowEngine;
use App\FluxIntelligence\RuleEngine;
class WorkflowTest extends TestCase {
    use RefreshDatabase;
    private function owner(string $email): User {
        $org=Organization::create(['name'=>$email,'slug'=>$email]);
        $u=new User(['name'=>'Owner','email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();return $u;
    }
    public function test_workflows_require_approval_and_are_idempotent_and_scoped(): void {
        Http::fake();
        $a=$this->owner('a@example.com');$b=$this->owner('b@example.com');
        $this->actingAs($a)->post('/rules',['name'=>'Low activity','condition'=>'event_below','window_hours'=>24,'threshold'=>1])->assertRedirect();
        $rule=BusinessRule::firstOrFail();
        $data=['business_rule_id'=>$rule->id,'name'=>'Private review','action'=>'create_review_item','requires_approval'=>1];
        $this->actingAs($b)->post('/workflows',$data)->assertNotFound();
        $this->actingAs($a)->post('/workflows',$data)->assertRedirect();
        app(RuleEngine::class)->evaluate($a->organization_id,$rule->id);
        app(RuleEngine::class)->evaluate($a->organization_id,$rule->id);
        $run=WorkflowRun::firstOrFail();
        $this->assertDatabaseCount('workflow_runs',1);
        $engine=app(WorkflowEngine::class);
        $this->assertSame(0,$engine->tick());
        $this->actingAs($b)->post('/workflows/runs/'.$run->id.'/decide',['approve'=>1])->assertNotFound();
        $this->get('/workflows')->assertOk()->assertDontSee('Private review');
        $this->actingAs($a)->post('/workflows/runs/'.$run->id.'/decide',['approve'=>1])->assertRedirect();
        $this->assertSame(1,$engine->tick());
        $this->assertSame(0,$engine->tick());
        $this->assertDatabaseCount('workflow_review_items',1);
        $this->assertSame('succeeded',$run->fresh()->status);
        $this->actingAs($a)->get('/workflows')->assertOk()->assertSee('Private review')->assertSee('triggered by alert “Low activity”',false)
            ->assertSee('Review: Private review',false)->assertDontSee('Workflow #'.$run->workflow_id);
        Http::assertNothingSent();
    }
    public function test_automatic_internal_action_and_rejection(): void {
        $a=$this->owner('a@example.com');
        $this->actingAs($a)->post('/rules',['name'=>'Low activity','condition'=>'event_below','window_hours'=>24,'threshold'=>1]);
        $rule=BusinessRule::firstOrFail();
        foreach([0,1] as $approval){$this->post('/workflows',['business_rule_id'=>$rule->id,'name'=>'Review '.$approval,'action'=>'create_review_item','requires_approval'=>$approval])->assertRedirect();}
        app(RuleEngine::class)->evaluate($a->organization_id,$rule->id);
        $run=WorkflowRun::where('status','awaiting_approval')->firstOrFail();
        $this->post('/workflows/runs/'.$run->id.'/decide',['approve'=>0])->assertRedirect();
        $this->assertSame(1,app(WorkflowEngine::class)->tick());
        $this->assertSame('rejected',$run->fresh()->status);
        $this->assertDatabaseCount('workflow_review_items',1);
    }
}
