<?php
declare(strict_types=1);

namespace App\Modules\Explanation\Domain;

final class ExplanationComposer
{
    public const VERSION = 1;

    /**
     * Composes a single, honest explanation of a claim's current state from
     * already-computed outputs of Truth-02 (claim + evidence links), Truth-03
     * (reliability assessment) and Truth-04 (adjudication, if any). Adds no new
     * metric and invents nothing: every field here is a direct read of, or a
     * plain-English restatement of, something those modules already computed.
     *
     * $claim: the array shape returned by ClaimGraph::find().
     * $evidenceLinks: the array shape returned by ClaimGraph::evidenceLinks().
     * $reliability: the array shape returned by ClaimReliability::assess().
     * $adjudication: the array shape returned by ContradictionAdjudication::current(), or null.
     */
    public static function compose(array $claim, array $evidenceLinks, array $reliability, ?array $adjudication): array
    {
        return [
            'claim_identity' => $claim['identity'],
            'statement' => $claim['statement'],
            'status' => $claim['status'],
            'conclusion' => $claim['evidence_state'],
            'confidence_summary' => [
                'coverage' => $reliability['coverage'],
                'freshness' => $reliability['freshness'],
                'verification_state' => $reliability['verification_state'],
                'historical_reliability' => $reliability['historical_reliability'],
            ],
            'evidence_counts' => $claim['evidence_counts'],
            'evidence' => array_map(fn ($link) => [
                'evidence_identity' => $link['evidence_identity'],
                'relationship' => $link['relationship'],
                'linked_at' => $link['created_at'],
            ], $evidenceLinks),
            'adjudication' => $adjudication === null ? null : [
                'resolution' => $adjudication['resolution'],
                'rationale' => $adjudication['rationale'],
                'resolved_at' => $adjudication['resolved_at'],
            ],
            'narrative' => self::narrative($claim, $reliability, $adjudication),
            'explanation_version' => self::VERSION,
        ];
    }

    private static function narrative(array $claim, array $reliability, ?array $adjudication): string
    {
        $counts = $claim['evidence_counts'];
        $sentences = [];
        $sentences[] = sprintf(
            'This claim is currently %s: %d piece(s) of evidence support it, %d contradict it, and %d are marked insufficient.',
            $claim['evidence_state'], $counts['supports'], $counts['contradicts'], $counts['insufficient'],
        );
        $verification = $reliability['verification_state'] === 'unknown'
            ? 'no evidence attached yet to verify'
            : str_replace('_', ' ', (string) $reliability['verification_state']);
        $sentences[] = sprintf(
            'Evidence coverage is %s, freshness is %s, and this claim has %s.',
            $reliability['coverage'], $reliability['freshness'], $verification,
        );
        if (in_array($claim['evidence_state'], ['contested', 'contradicted'], true)) {
            $sentences[] = $adjudication === null
                ? 'This contradiction has not yet been resolved by a human reviewer.'
                : sprintf('A human reviewer resolved this as "%s": %s', $adjudication['resolution'], $adjudication['rationale']);
        }
        return implode(' ', $sentences);
    }
}
