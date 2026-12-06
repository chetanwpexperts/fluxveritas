<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Modules\Events\Contracts\BusinessEvent;
use App\Modules\Events\Contracts\EventConsumer;
use App\Modules\Events\Infrastructure\EventDeliveryProcessor;
use App\Modules\Events\Infrastructure\EventReceiptConsumer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class EventDeliveryProcessorTest extends TestCase
{
    use RefreshDatabase;

    private function event(string $slug, int $subject = 1): int
    {
        $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
        return DB::table('business_events')->insertGetId(['organization_id'=>$org->id,
            'event_type'=>BusinessEvent::RULE_ALERT_CREATED,'subject_id'=>$subject,
            'schema_version'=>1,'occurred_at'=>now()->utc()]);
    }

    public function test_delivery_is_bounded_and_duplicate_safe_across_tenants(): void
    {
        $a=$this->event('a'); $b=$this->event('b');
        $processor=app(EventDeliveryProcessor::class);
        self::assertSame(1,$processor->tick(1)['completed']);
        self::assertSame(1,$processor->tick(1)['completed']);
        self::assertSame(0,$processor->tick()['completed']);
        $this->assertDatabaseCount('business_event_receipts',2);
        foreach ([$a,$b] as $id) {
            $this->assertDatabaseHas('business_event_receipts',['business_event_id'=>$id,'consumer'=>EventReceiptConsumer::NAME]);
        }
        $delivery=DB::table('business_event_deliveries')->first();
        self::assertSame('skipped',$processor->deliver($delivery->id));
        self::assertSame(1,(int)$delivery->attempts);
    }

    public function test_failure_rolls_back_effects_and_retries_are_bounded(): void
    {
        $this->freezeTime();
        $this->event('a');
        $consumer=new class implements EventConsumer {
            public function handle(int $eventId,BusinessEvent $event): void
            {
                (new EventReceiptConsumer())->handle($eventId,$event);
                throw new \RuntimeException('Sensitive test error must not be persisted');
            }
        };
        $processor=new EventDeliveryProcessor($consumer);
        self::assertSame(1,$processor->tick()['retry']);
        $this->assertDatabaseCount('business_event_receipts',0);
        self::assertSame(0,$processor->tick()['retry']);
        $this->travel(31)->seconds();
        self::assertSame(1,$processor->tick()['retry']);
        $this->travel(61)->seconds();
        self::assertSame(1,$processor->tick()['failed']);
        $this->assertDatabaseCount('business_event_receipts',0);
        $this->assertDatabaseHas('business_event_deliveries',['status'=>'failed','attempts'=>3,'error_code'=>'consumer_failed']);
        $this->travel(10)->minutes();
        self::assertSame(0,$processor->tick()['failed']);
    }

    public function test_retry_can_recover_and_commit_exactly_one_receipt(): void
    {
        $this->freezeTime();
        $this->event('a');
        $consumer=new class implements EventConsumer {
            private int $calls=0;
            public function handle(int $eventId,BusinessEvent $event): void
            {
                (new EventReceiptConsumer())->handle($eventId,$event);
                if (++$this->calls === 1) {
                    throw new \RuntimeException('Transient failure');
                }
            }
        };
        $processor=new EventDeliveryProcessor($consumer);
        self::assertSame(1,$processor->tick()['retry']);
        $this->assertDatabaseCount('business_event_receipts',0);
        $this->travel(31)->seconds();
        self::assertSame(1,$processor->tick()['completed']);
        $this->assertDatabaseCount('business_event_receipts',1);
        $this->assertDatabaseHas('business_event_deliveries',['status'=>'completed','attempts'=>2,'error_code'=>null]);
    }
}
