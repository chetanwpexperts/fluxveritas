<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Evidence\Application\DescribeEvidence;
use PHPUnit\Framework\TestCase;

final class EvidenceProvenanceTest extends TestCase
{
    public function test_identity_is_stable_and_content_changes_are_detectable(): void
    {
        $service=new DescribeEvidence();
        $at=new \DateTimeImmutable('2026-12-07T12:00:00+05:30');
        $a=$service->describe(1,'tasks',['record_id'=>5],'Task','Due yesterday',$at);
        $b=$service->describe(1,'tasks',['record_id'=>5],'Changed','Due yesterday',$at->modify('+1 day'));
        $c=$service->describe(1,'tasks',['record_id'=>5],'Task','Due yesterday',$at->modify('+1 day'));
        self::assertSame($a['evidence_id'],$b['evidence_id']);
        self::assertNotSame($a['content_sha256'],$b['content_sha256']);
        self::assertSame($a['content_sha256'],$c['content_sha256']);
        self::assertSame('2026-12-07T06:30:00Z',$a['observed_at']);
        self::assertSame('not_independently_verified',$a['verification']);
        self::assertNotSame($a['evidence_id'],$service->describe(2,'tasks',['record_id'=>5],'Task','Due yesterday',$at)['evidence_id']);
        self::assertNotSame($a['evidence_id'],$service->describe(1,'sync_runs',['record_id'=>5],'Task','Due yesterday',$at)['evidence_id']);
    }

    public function test_aggregate_identity_uses_window_not_count(): void
    {
        $service=new DescribeEvidence();
        $at=new \DateTimeImmutable('2026-12-07T00:00:00Z');
        $a=$service->describe(1,'event_feed',['start'=>'2026-11-30','end'=>'2026-12-07'],'Window','0 events',$at);
        $b=$service->describe(1,'event_feed',['start'=>'2026-11-30','end'=>'2026-12-07'],'Window','2 events',$at);
        $c=$service->describe(1,'event_feed',['start'=>'2026-11-23','end'=>'2026-11-30'],'Window','0 events',$at);
        self::assertSame($a['evidence_id'],$b['evidence_id']);
        self::assertNotSame($a['content_sha256'],$b['content_sha256']);
        self::assertNotSame($a['evidence_id'],$c['evidence_id']);
        self::assertSame('recorded_aggregate',$a['classification']);
    }

    public function test_invalid_date_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new DescribeEvidence())->describe(1,'event_feed',['start'=>'2026-02-30','end'=>'2026-03-09'],'Window','0 events',new \DateTimeImmutable());
    }

    public function test_unsupported_record_source_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new DescribeEvidence())->describe(1,'users',['record_id'=>1],'User','Private',new \DateTimeImmutable());
    }
}
