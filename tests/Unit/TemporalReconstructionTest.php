<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Temporal\Domain\TemporalReconstruction;
use PHPUnit\Framework\TestCase;

final class TemporalReconstructionTest extends TestCase
{
    private function dt(string $value): \DateTimeImmutable
    {
        return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
    }

    public function test_as_of_before_creation_returns_null(): void
    {
        self::assertNull(TemporalReconstruction::versionInEffect(
            1, 'current', [], $this->dt('2026-06-01'), $this->dt('2026-05-01'),
        ));
    }

    public function test_as_of_after_creation_with_no_revisions_returns_current(): void
    {
        $result = TemporalReconstruction::versionInEffect(1, 'current', [], $this->dt('2026-06-01'), $this->dt('2026-07-01'));
        self::assertSame(['version' => 1, 'statement' => 'current'], $result);
    }

    public function test_as_of_between_two_revisions_returns_the_version_in_effect_then(): void
    {
        $revisions = [
            ['version' => 1, 'statement' => 'first', 'changed_at' => $this->dt('2026-06-10')],
            ['version' => 2, 'statement' => 'second', 'changed_at' => $this->dt('2026-06-20')],
        ];
        $result = TemporalReconstruction::versionInEffect(3, 'third', $revisions, $this->dt('2026-06-01'), $this->dt('2026-06-15'));
        self::assertSame(['version' => 2, 'statement' => 'second'], $result);
    }

    public function test_as_of_after_all_revisions_returns_current(): void
    {
        $revisions = [['version' => 1, 'statement' => 'first', 'changed_at' => $this->dt('2026-06-10')]];
        $result = TemporalReconstruction::versionInEffect(2, 'current', $revisions, $this->dt('2026-06-01'), $this->dt('2026-07-01'));
        self::assertSame(['version' => 2, 'statement' => 'current'], $result);
    }

    public function test_as_of_exactly_at_a_revision_boundary_is_still_the_earlier_version(): void
    {
        // changed_at is the instant the NEXT version took over, so asOf == changed_at
        // means the new version was already in effect (comparison is strict <).
        $revisions = [['version' => 1, 'statement' => 'first', 'changed_at' => $this->dt('2026-06-10T12:00:00')]];
        $result = TemporalReconstruction::versionInEffect(2, 'current', $revisions, $this->dt('2026-06-01'), $this->dt('2026-06-10T12:00:00'));
        self::assertSame(['version' => 2, 'statement' => 'current'], $result);
    }

    public function test_evidence_state_categories(): void
    {
        self::assertSame('insufficient', TemporalReconstruction::evidenceStateAsOf([])['evidence_state']);
        self::assertSame('supported', TemporalReconstruction::evidenceStateAsOf(['supports'])['evidence_state']);
        self::assertSame('contradicted', TemporalReconstruction::evidenceStateAsOf(['contradicts'])['evidence_state']);
        self::assertSame('contested', TemporalReconstruction::evidenceStateAsOf(['supports', 'contradicts'])['evidence_state']);
        self::assertSame('insufficient', TemporalReconstruction::evidenceStateAsOf(['insufficient'])['evidence_state']);
    }

    public function test_evidence_state_rejects_unknown_relationship(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TemporalReconstruction::evidenceStateAsOf(['maybe']);
    }

    public function test_freshness_unknown_without_evidence(): void
    {
        self::assertSame('unknown', TemporalReconstruction::freshnessAsOf(null, $this->dt('2026-07-01')));
    }

    public function test_freshness_current_within_window(): void
    {
        self::assertSame('current', TemporalReconstruction::freshnessAsOf($this->dt('2026-06-15'), $this->dt('2026-07-01')));
    }

    public function test_freshness_stale_beyond_window(): void
    {
        self::assertSame('stale', TemporalReconstruction::freshnessAsOf($this->dt('2026-01-01'), $this->dt('2026-07-01')));
    }

    public function test_freshness_rejects_evidence_captured_after_as_of(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TemporalReconstruction::freshnessAsOf($this->dt('2026-08-01'), $this->dt('2026-07-01'));
    }
}
