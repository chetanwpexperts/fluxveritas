<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\IntegrationEvent;
use App\Models\BusinessRule;
use App\Models\BusinessAlert;
use App\Models\SyncRun;
use App\FluxIntelligence\RuleEngine;
class BusinessRuleTest extends TestCase {
    use RefreshDatabase;
    private function owner(string $email): User {
        $org=Organization::create(['name'=>$email,'slug'=>$email]);
        $u=new User(['name'=>'Owner','email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();return $u;
    }
    private function connection(User $u): ToolConnection{
        return ToolConnection::create(['organization_id'=>$u->organization_id,'driver'=>'github','resource'=>'example/project','credential'=>'token']);
    }
    public function test_rule_alerts_are_transition_based_and_tenant_scoped(): void {
        Http::fake();
        $a=$this->owner('a@example.com');$b=$this->owner('b@example.com');
        $ca=$this->connection($a);$cb=$this->connection($b);
        IntegrationEvent::create(['tool_connection_id'=>$cb->id,'external_id'=>'other','kind'=>'commit','occurred_at'=>now(),'metadata'=>[]]);
        $this->actingAs($a)->post('/rules',['name'=>'Tenant A commit rule','condition'=>'event_at_least','source_type'=>'github','event_kind'=>'commit','window_hours'=>24,'threshold'=>1])->assertRedirect();
        $rule=BusinessRule::firstOrFail();
        $engine=app(RuleEngine::class);
        $this->assertSame(0,$engine->tick());
        $event=IntegrationEvent::create(['tool_connection_id'=>$ca->id,'external_id'=>'own','kind'=>'commit','occurred_at'=>now(),'metadata'=>[]]);
        $this->post('/rules/'.$rule->id.'/evaluate')->assertRedirect();
        $this->post('/rules/'.$rule->id.'/evaluate')->assertRedirect();
        $this->assertDatabaseCount('business_alerts',1);
        $alert=BusinessAlert::firstOrFail();
        $this->actingAs($b)->get('/rules')->assertOk()->assertDontSee('Tenant A commit rule');
        $this->post('/rules/'.$rule->id.'/evaluate')->assertNotFound();
        $this->post('/rules/alerts/'.$alert->id.'/ack')->assertNotFound();
        $this->actingAs($a)->post('/rules/alerts/'.$alert->id.'/ack')->assertRedirect();
        $this->assertNotNull($alert->fresh()->acknowledged_at);
        $event->delete();
        $engine->evaluate($a->organization_id,$rule->id);
        IntegrationEvent::create(['tool_connection_id'=>$ca->id,'external_id'=>'new','kind'=>'commit','occurred_at'=>now(),'metadata'=>[]]);
        $engine->evaluate($a->organization_id,$rule->id);
        $this->assertDatabaseCount('business_alerts',2);
        Http::assertNothingSent();
    }
    public function test_sync_failure_and_disabled_rule(): void {
        $a=$this->owner('a@example.com');$c=$this->connection($a);
        SyncRun::create(['tool_connection_id'=>$c->id,'status'=>'failed','finished_at'=>now()]);
        $this->actingAs($a)->post('/rules',['name'=>'Failures','condition'=>'sync_failed','window_hours'=>24,'threshold'=>1])->assertRedirect();
        $rule=BusinessRule::firstOrFail();
        $this->post('/rules/'.$rule->id.'/toggle',['enabled'=>0])->assertRedirect();
        $this->assertSame(0,app(RuleEngine::class)->tick());
        $this->post('/rules/'.$rule->id.'/toggle',['enabled'=>1])->assertRedirect();
        $this->assertSame(1,app(RuleEngine::class)->tick());
        $this->assertSame(1,BusinessAlert::firstOrFail()->observed_count);
    }
}
