<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Reliability\Domain\ReliabilityPolicy;
use PHPUnit\Framework\TestCase;

final class ReliabilityPolicyTest extends TestCase
{
    public function test_coverage_boundaries(): void
    {
        self::assertSame('insufficient', ReliabilityPolicy::coverage(0));
        self::assertSame('single_source', ReliabilityPolicy::coverage(1));
        self::assertSame('multi_source', ReliabilityPolicy::coverage(2));
        self::assertSame('multi_source', ReliabilityPolicy::coverage(50));
    }

    public function test_coverage_rejects_negative_count(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ReliabilityPolicy::coverage(-1);
    }

    public function test_freshness_unknown_without_evidence(): void
    {
        self::assertSame('unknown', ReliabilityPolicy::freshness(null, new \DateTimeImmutable('2026-12-08T00:00:00Z')));
    }

    public function test_freshness_current_at_exact_window_boundary(): void
    {
        $now = new \DateTimeImmutable('2026-12-31T00:00:00Z');
        $captured = $now->modify('-'.ReliabilityPolicy::FRESHNESS_WINDOW_DAYS.' days');
        self::assertSame('current', ReliabilityPolicy::freshness($captured, $now));
    }

    public function test_freshness_stale_just_past_window(): void
    {
        $now = new \DateTimeImmutable('2026-12-31T00:00:00Z');
        $captured = $now->modify('-'.(ReliabilityPolicy::FRESHNESS_WINDOW_DAYS + 1).' days');
        self::assertSame('stale', ReliabilityPolicy::freshness($captured, $now));
    }

    public function test_freshness_rejects_future_capture(): void
    {
        $now = new \DateTimeImmutable('2026-12-08T00:00:00Z');
        $this->expectException(\InvalidArgumentException::class);
        ReliabilityPolicy::freshness($now->modify('+1 day'), $now);
    }

    public function test_verification_state(): void
    {
        self::assertSame('unknown', ReliabilityPolicy::verificationState(false));
        self::assertSame('not_independently_verified', ReliabilityPolicy::verificationState(true));
    }
}
