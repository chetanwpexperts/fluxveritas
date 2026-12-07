<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class EvidenceProvenanceTest extends TestCase
{
    use RefreshDatabase;

    private function event(int $org): int
    {
        return DB::table('business_events')->insertGetId([
            'organization_id'=>$org,'event_type'=>'rule.alert.created','subject_id'=>7,
            'schema_version'=>1,'occurred_at'=>'2026-12-07 01:02:03',
        ]);
    }

    public function test_capture_is_idempotent_and_tenant_scoped(): void
    {
        $a=Organization::create(['name'=>'A','slug'=>'a']);
        $b=Organization::create(['name'=>'B','slug'=>'b']);
        $event=$this->event($a->id);
        $service=app(EvidenceProvenance::class);
        self::assertNull($service->captureBusinessEvent($b->id,$event));
        $snapshot=$service->captureBusinessEvent($a->id,$event);
        self::assertNotNull($snapshot);
        self::assertSame('2026-12-07T01:02:03Z',$snapshot['source_occurred_at']);
        self::assertSame($snapshot,$service->captureBusinessEvent($a->id,$event));
        self::assertSame($snapshot,$service->find($a->id,$snapshot['identity']));
        self::assertNull($service->find($b->id,$snapshot['identity']));
        $this->assertDatabaseCount('evidence_provenance',1);
        self::assertNotSame($snapshot['identity'],$service->captureBusinessEvent($b->id,$this->event($b->id))['identity']);
    }

    public function test_source_change_does_not_overwrite_snapshot(): void
    {
        $a=Organization::create(['name'=>'A','slug'=>'a']);
        $event=$this->event($a->id);
        $service=app(EvidenceProvenance::class);
        $snapshot=$service->captureBusinessEvent($a->id,$event);
        DB::table('business_events')->where('id',$event)->update(['subject_id'=>8]);
        try {
            $service->captureBusinessEvent($a->id,$event);
            self::fail('Conflicting source accepted');
        } catch (\LogicException $e) {
            self::assertSame('Conflicting evidence snapshot or persistence failure',$e->getMessage());
        }
        self::assertSame($snapshot,$service->find($a->id,$snapshot['identity']));
    }

    public function test_snapshot_tampering_detected(): void
    {
        $a=Organization::create(['name'=>'A','slug'=>'a']);
        $service=app(EvidenceProvenance::class);
        $snapshot=$service->captureBusinessEvent($a->id,$this->event($a->id));
        DB::table('evidence_provenance')->where('organization_id',$a->id)->update(['subject_id'=>99]);
        $this->expectException(\LogicException::class);
        $service->find($a->id,$snapshot['identity']);
    }

    public function test_capture_rolls_back_with_outer_transaction(): void
    {
        $a=Organization::create(['name'=>'A','slug'=>'a']);
        $event=$this->event($a->id);
        DB::beginTransaction();
        try {
            app(EvidenceProvenance::class)->captureBusinessEvent($a->id,$event);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('evidence_provenance',0);
    }
}
