<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Goals\Contracts\GoalMeasurement;
use App\Modules\Identity\Contracts\ActorContext;
use PHPUnit\Framework\TestCase;

final class VersionedContractTest extends TestCase
{
    public function test_unknown_and_zero_are_distinct_and_time_is_utc(): void
    {
        $time = new \DateTimeImmutable('2026-12-06T17:30:00+05:30');
        self::assertSame(['schema_version'=>1,'observed_value'=>null,'coverage'=>'no_source','captured_at'=>'2026-12-06T12:00:00.000000Z'],
            (new GoalMeasurement(null,'no_source',$time))->toArray());
        self::assertSame(0,(new GoalMeasurement(0,'partial_source',$time))->toArray()['observed_value']);
    }

    public function test_invalid_identity_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ActorContext(1,0);
    }

    public function test_unknown_cannot_claim_complete_coverage(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new GoalMeasurement(null,'observed_records',new \DateTimeImmutable());
    }
}
