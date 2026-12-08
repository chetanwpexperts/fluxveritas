<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Explanation\Domain\ExplanationComposer;
use PHPUnit\Framework\TestCase;

final class ExplanationComposerTest extends TestCase
{
    private function claim(string $evidenceState, array $counts, string $statement = 'At risk.'): array
    {
        return [
            'identity' => 'abc123', 'statement' => $statement, 'status' => 'open',
            'evidence_state' => $evidenceState, 'evidence_counts' => $counts,
        ];
    }

    private function reliability(string $coverage, string $freshness, string $verification): array
    {
        return ['coverage' => $coverage, 'freshness' => $freshness, 'verification_state' => $verification, 'historical_reliability' => 'insufficient_data'];
    }

    public function test_passthrough_fields(): void
    {
        $claim = $this->claim('insufficient', ['supports' => 0, 'contradicts' => 0, 'insufficient' => 0]);
        $result = ExplanationComposer::compose($claim, [], $this->reliability('insufficient', 'unknown', 'unknown'), null);
        self::assertSame('abc123', $result['claim_identity']);
        self::assertSame('At risk.', $result['statement']);
        self::assertSame('open', $result['status']);
        self::assertSame('insufficient', $result['conclusion']);
        self::assertSame([], $result['evidence']);
        self::assertNull($result['adjudication']);
        self::assertSame(1, $result['explanation_version']);
    }

    public function test_evidence_links_are_mapped_to_their_public_shape(): void
    {
        $claim = $this->claim('supported', ['supports' => 1, 'contradicts' => 0, 'insufficient' => 0]);
        $links = [['evidence_identity' => 'ev1', 'relationship' => 'supports', 'created_at' => '2026-01-01 00:00:00']];
        $result = ExplanationComposer::compose($claim, $links, $this->reliability('single_source', 'current', 'not_independently_verified'), null);
        self::assertSame([['evidence_identity' => 'ev1', 'relationship' => 'supports', 'linked_at' => '2026-01-01 00:00:00']], $result['evidence']);
    }

    public function test_narrative_for_insufficient_claim(): void
    {
        $claim = $this->claim('insufficient', ['supports' => 0, 'contradicts' => 0, 'insufficient' => 0]);
        $result = ExplanationComposer::compose($claim, [], $this->reliability('insufficient', 'unknown', 'unknown'), null);
        self::assertSame(
            'This claim is currently insufficient: 0 piece(s) of evidence support it, 0 contradict it, and 0 are marked insufficient. '.
            'Evidence coverage is insufficient, freshness is unknown, and this claim has no evidence attached yet to verify.',
            $result['narrative'],
        );
    }

    public function test_narrative_for_supported_claim_has_no_adjudication_sentence(): void
    {
        $claim = $this->claim('supported', ['supports' => 2, 'contradicts' => 0, 'insufficient' => 0]);
        $result = ExplanationComposer::compose($claim, [], $this->reliability('multi_source', 'current', 'not_independently_verified'), null);
        self::assertSame(
            'This claim is currently supported: 2 piece(s) of evidence support it, 0 contradict it, and 0 are marked insufficient. '.
            'Evidence coverage is multi_source, freshness is current, and this claim has not independently verified.',
            $result['narrative'],
        );
    }

    public function test_narrative_for_contested_claim_without_adjudication(): void
    {
        $claim = $this->claim('contested', ['supports' => 1, 'contradicts' => 1, 'insufficient' => 0]);
        $result = ExplanationComposer::compose($claim, [], $this->reliability('single_source', 'current', 'not_independently_verified'), null);
        self::assertStringEndsWith('This contradiction has not yet been resolved by a human reviewer.', $result['narrative']);
        self::assertNull($result['adjudication']);
    }

    public function test_narrative_for_contested_claim_with_adjudication(): void
    {
        $claim = $this->claim('contested', ['supports' => 1, 'contradicts' => 1, 'insufficient' => 0]);
        $adjudication = ['resolution' => 'supported', 'rationale' => 'The contradicting report was retracted.', 'resolved_at' => '2026-02-01 00:00:00'];
        $result = ExplanationComposer::compose($claim, [], $this->reliability('multi_source', 'current', 'not_independently_verified'), $adjudication);
        self::assertStringEndsWith('A human reviewer resolved this as "supported": The contradicting report was retracted.', $result['narrative']);
        self::assertSame($adjudication, $result['adjudication']);
    }

    public function test_narrative_for_contradicted_claim_also_mentions_adjudication_state(): void
    {
        $claim = $this->claim('contradicted', ['supports' => 0, 'contradicts' => 1, 'insufficient' => 0]);
        $result = ExplanationComposer::compose($claim, [], $this->reliability('single_source', 'stale', 'not_independently_verified'), null);
        self::assertStringEndsWith('This contradiction has not yet been resolved by a human reviewer.', $result['narrative']);
    }
}
