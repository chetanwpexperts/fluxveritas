<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Modules\Events\Infrastructure\EventDeliveryProcessor;
use App\Modules\Events\Infrastructure\EventRetention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class EventResourceGovernanceTest extends TestCase
{
    use RefreshDatabase;

    private function seedEvent(int $org,int $subject): int
    {
        return DB::table('business_events')->insertGetId(['organization_id'=>$org,'event_type'=>'rule.alert.created',
            'subject_id'=>$subject,'schema_version'=>1,'occurred_at'=>now()->utc()->subDays(100)]);
    }

    public function test_burst_from_one_tenant_does_not_fill_first_batch(): void
    {
        $a=Organization::create(['name'=>'A','slug'=>'a']);
        $b=Organization::create(['name'=>'B','slug'=>'b']);
        for($i=1;$i<=8;$i++) {$this->seedEvent($a->id,$i);}
        $small=$this->seedEvent($b->id,1);
        self::assertSame(2,app(EventDeliveryProcessor::class)->tick(2)['completed']);
        $this->assertDatabaseHas('business_event_receipts',['business_event_id'=>$small]);
        $this->assertDatabaseCount('business_event_receipts',2);
    }

    public function test_retention_is_explicit_tenant_scoped_and_excludes_unfinished_work(): void
    {
        $this->freezeTime();
        $a=Organization::create(['name'=>'A','slug'=>'a']);
        $b=Organization::create(['name'=>'B','slug'=>'b']);
        $old=$this->seedEvent($a->id,1);$foreign=$this->seedEvent($b->id,1);
        app(EventDeliveryProcessor::class)->tick();
        DB::table('business_event_deliveries')->update(['completed_at'=>now()->utc()->subDays(100)]);
        $pending=$this->seedEvent($a->id,2);
        $retention=app(EventRetention::class);
        self::assertSame(1,$retention->prune($a->id));
        $this->assertDatabaseCount('business_events',3);
        self::assertSame(1,$retention->prune($a->id,true));
        $this->assertDatabaseMissing('business_events',['id'=>$old]);
        $this->assertDatabaseHas('business_events',['id'=>$foreign]);
        $this->assertDatabaseHas('business_events',['id'=>$pending]);
        $this->assertDatabaseMissing('business_event_receipts',['business_event_id'=>$old]);
    }
}
