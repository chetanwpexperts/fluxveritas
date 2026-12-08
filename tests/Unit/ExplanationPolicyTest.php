<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Explanation\Domain\ExplanationPolicy;
use PHPUnit\Framework\TestCase;

final class ExplanationPolicyTest extends TestCase
{
    public function test_retraction_wins_over_adjudication_and_evidence(): void
    {
        self::assertSame(['conclusion' => 'retracted', 'basis' => 'lifecycle'],
            ExplanationPolicy::conclusion('retracted', 'supported', 'supported'));
    }

    public function test_current_adjudication_wins_over_evidence_state(): void
    {
        self::assertSame(['conclusion' => 'adjudicated_supported', 'basis' => 'human_adjudication'],
            ExplanationPolicy::conclusion('open', 'contradicted', 'supported'));
        self::assertSame(['conclusion' => 'adjudicated_unresolved', 'basis' => 'human_adjudication'],
            ExplanationPolicy::conclusion('open', 'contested', 'unresolved'));
    }

    public function test_evidence_state_maps_to_conclusion_without_adjudication(): void
    {
        $map = [
            'supported' => 'supported_by_evidence',
            'contradicted' => 'contradicted_by_evidence',
            'contested' => 'contested_awaiting_review',
            'insufficient' => 'insufficient_evidence',
        ];
        foreach ($map as $state => $conclusion) {
            self::assertSame(['conclusion' => $conclusion, 'basis' => 'evidence'], ExplanationPolicy::conclusion('open', $state, null));
        }
    }

    public function test_unknown_inputs_are_rejected(): void
    {
        foreach ([['open', 'probably', null], ['open', 'supported', 'maybe']] as [$status, $state, $adj]) {
            try {
                ExplanationPolicy::conclusion($status, $state, $adj);
                self::fail('Expected rejection');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        ExplanationPolicy::evidenceReasons([['evidence_identity' => 'a', 'relationship' => 'implies']]);
    }

    public function test_evidence_reasons_group_dedupe_sort_and_omit_empty(): void
    {
        $reasons = ExplanationPolicy::evidenceReasons([
            ['evidence_identity' => 'c', 'relationship' => 'contradicts'],
            ['evidence_identity' => 'b', 'relationship' => 'supports'],
            ['evidence_identity' => 'a', 'relationship' => 'supports'],
            ['evidence_identity' => 'a', 'relationship' => 'supports'],
        ]);
        self::assertSame([
            ['code' => 'supporting_evidence', 'evidence' => ['a', 'b']],
            ['code' => 'contradicting_evidence', 'evidence' => ['c']],
        ], $reasons);
        self::assertSame([], ExplanationPolicy::evidenceReasons([]));
    }

    public function test_caveats_for_a_claim_with_no_evidence(): void
    {
        self::assertSame(['no_evidence', 'historical_reliability_unavailable'],
            ExplanationPolicy::caveats(false, 'insufficient', 'unknown', 'unknown', 'insufficient_data', 'insufficient', null, false));
    }

    public function test_caveats_are_emitted_in_fixed_order(): void
    {
        self::assertSame([
            'single_source', 'stale_evidence', 'not_independently_verified',
            'historical_reliability_unavailable', 'adjudication_overrides_evidence', 'evidence_added_since_adjudication',
        ], ExplanationPolicy::caveats(true, 'single_source', 'stale', 'not_independently_verified', 'insufficient_data', 'contradicted', 'supported', true));
    }

    public function test_freshness_unknown_only_flagged_when_evidence_exists(): void
    {
        self::assertContains('freshness_unknown',
            ExplanationPolicy::caveats(true, 'multi_source', 'unknown', 'not_independently_verified', 'insufficient_data', 'supported', null, false));
        self::assertNotContains('freshness_unknown',
            ExplanationPolicy::caveats(false, 'insufficient', 'unknown', 'unknown', 'insufficient_data', 'insufficient', null, false));
    }

    public function test_adjudication_caveats_need_an_adjudication(): void
    {
        $none = ExplanationPolicy::caveats(true, 'multi_source', 'current', 'not_independently_verified', 'insufficient_data', 'contested', null, true);
        self::assertNotContains('evidence_added_since_adjudication', $none);
        self::assertNotContains('adjudication_overrides_evidence', $none);
        $agree = ExplanationPolicy::caveats(true, 'multi_source', 'current', 'not_independently_verified', 'insufficient_data', 'contested', 'supported', false);
        self::assertNotContains('adjudication_overrides_evidence', $agree);
    }
}
