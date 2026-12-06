<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\FluxIntelligence\RuleEngine;
use App\Models\BusinessAlert;
use App\Models\BusinessRule;
use App\Models\Organization;
use App\Modules\Events\Contracts\BusinessEvent;
use App\Modules\Events\Contracts\BusinessEventRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BusinessEventRecorderTest extends TestCase
{
    use RefreshDatabase;

    private function rule(Organization $org): BusinessRule
    {
        return BusinessRule::create(['organization_id'=>$org->id,'name'=>'Low activity',
            'condition'=>'event_below','window_hours'=>24,'threshold'=>1,'enabled'=>true]);
    }

    public function test_event_is_atomic_with_alert_and_repeated_evaluation_does_not_duplicate(): void
    {
        $org=Organization::create(['name'=>'A','slug'=>'a']);
        $rule=$this->rule($org);
        $engine=app(RuleEngine::class);
        self::assertTrue($engine->evaluate($org->id,$rule->id));
        self::assertFalse($engine->evaluate($org->id,$rule->id));
        $alert=BusinessAlert::sole();
        $this->assertDatabaseCount('business_events',1);
        $this->assertDatabaseHas('business_events',['organization_id'=>$org->id,'event_type'=>'rule.alert.created',
            'subject_id'=>$alert->id,'schema_version'=>1]);
        $event=DB::table('business_events')->first();
        $recorder=app(BusinessEventRecorder::class);
        $envelope=new BusinessEvent($org->id,BusinessEvent::RULE_ALERT_CREATED,$alert->id,
            new \DateTimeImmutable($event->occurred_at,new \DateTimeZone('UTC')));
        DB::transaction(fn()=> $recorder->record($envelope));
        $this->assertDatabaseCount('business_events',1);
    }

    public function test_failed_recording_rolls_back_alert_and_rule_transition(): void
    {
        $org=Organization::create(['name'=>'A','slug'=>'a']);
        $rule=$this->rule($org);
        $recorder=\Mockery::mock(BusinessEventRecorder::class);
        $recorder->shouldReceive('record')->once()->andThrow(new \RuntimeException('Synthetic persistence failure'));
        $this->app->instance(BusinessEventRecorder::class,$recorder);
        try {
            app(RuleEngine::class)->evaluate($org->id,$rule->id);
            self::fail('Expected failure');
        } catch (\RuntimeException $e) {
            self::assertSame('Synthetic persistence failure',$e->getMessage());
        }
        $this->assertDatabaseCount('business_alerts',0);
        $this->assertDatabaseCount('business_events',0);
        self::assertFalse((bool)$rule->fresh()->last_matched);
    }

    public function test_foreign_source_is_rejected(): void
    {
        $a=Organization::create(['name'=>'A','slug'=>'a']);
        $b=Organization::create(['name'=>'B','slug'=>'b']);
        $rule=$this->rule($a);
        app(RuleEngine::class)->evaluate($a->id,$rule->id);
        $event=new BusinessEvent($b->id,BusinessEvent::RULE_ALERT_CREATED,BusinessAlert::sole()->id,new \DateTimeImmutable());
        try {
            DB::transaction(fn()=>app(BusinessEventRecorder::class)->record($event));
            self::fail('Foreign source accepted');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('Event source does not belong to organization',$e->getMessage());
        }
        $this->assertDatabaseCount('business_events',1);
    }
}
