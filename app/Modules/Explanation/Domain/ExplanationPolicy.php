<?php
declare(strict_types=1);

namespace App\Modules\Explanation\Domain;

/**
 * Pure rules that turn already-computed claim facts into an explanation. No framework
 * calls and no dependency on other modules' Domain layers: inputs arrive as plain values.
 */
final class ExplanationPolicy
{
    public const VERSION = 1;

    public const RELATIONSHIP_REASONS = [
        'supports' => 'supporting_evidence',
        'contradicts' => 'contradicting_evidence',
        'insufficient' => 'insufficient_evidence_links',
    ];

    /** Fixed, documented ordering so the output is deterministic and diffable. */
    public const CAVEAT_ORDER = [
        'no_evidence',
        'single_source',
        'stale_evidence',
        'freshness_unknown',
        'not_independently_verified',
        'historical_reliability_unavailable',
        'adjudication_overrides_evidence',
        'evidence_added_since_adjudication',
    ];

    /**
     * Retraction wins over everything; a current human adjudication wins over the raw
     * evidence state; otherwise the evidence state speaks for itself.
     *
     * @return array{conclusion:string, basis:string}
     */
    public static function conclusion(string $status, string $evidenceState, ?string $adjudication): array
    {
        if ($status === 'retracted') {
            return ['conclusion' => 'retracted', 'basis' => 'lifecycle'];
        }
        if ($adjudication !== null) {
            if (!in_array($adjudication, ['supported', 'contradicted', 'unresolved'], true)) {
                throw new \InvalidArgumentException('Unknown adjudication resolution');
            }
            return ['conclusion' => 'adjudicated_'.$adjudication, 'basis' => 'human_adjudication'];
        }
        $conclusion = match ($evidenceState) {
            'supported' => 'supported_by_evidence',
            'contradicted' => 'contradicted_by_evidence',
            'contested' => 'contested_awaiting_review',
            'insufficient' => 'insufficient_evidence',
            default => throw new \InvalidArgumentException('Unknown evidence state'),
        };
        return ['conclusion' => $conclusion, 'basis' => 'evidence'];
    }

    /**
     * Groups evidence identities by relationship into reasons, distinct and sorted, in
     * the fixed supports/contradicts/insufficient order. Empty groups are omitted.
     *
     * @param list<array{evidence_identity:string, relationship:string}> $links
     * @return list<array{code:string, evidence:list<string>}>
     */
    public static function evidenceReasons(array $links): array
    {
        $groups = [];
        foreach ($links as $link) {
            if (!isset(self::RELATIONSHIP_REASONS[$link['relationship']])) {
                throw new \InvalidArgumentException('Unknown relationship');
            }
            $groups[$link['relationship']][$link['evidence_identity']] = true;
        }
        $reasons = [];
        foreach (self::RELATIONSHIP_REASONS as $relationship => $code) {
            if (!isset($groups[$relationship])) {
                continue;
            }
            $evidence = array_keys($groups[$relationship]);
            sort($evidence, SORT_STRING);
            $reasons[] = ['code' => $code, 'evidence' => $evidence];
        }
        return $reasons;
    }

    /** @return list<string> */
    public static function caveats(
        bool $hasEvidence,
        string $coverage,
        string $freshness,
        string $verificationState,
        string $historicalReliability,
        string $evidenceState,
        ?string $adjudication,
        bool $evidenceAddedSinceAdjudication,
    ): array {
        $found = [];
        if (!$hasEvidence) {
            $found['no_evidence'] = true;
        }
        if ($coverage === 'single_source') {
            $found['single_source'] = true;
        }
        if ($freshness === 'stale') {
            $found['stale_evidence'] = true;
        }
        if ($freshness === 'unknown' && $hasEvidence) {
            $found['freshness_unknown'] = true;
        }
        if ($verificationState === 'not_independently_verified') {
            $found['not_independently_verified'] = true;
        }
        if ($historicalReliability === 'insufficient_data') {
            $found['historical_reliability_unavailable'] = true;
        }
        if (($adjudication === 'supported' && $evidenceState === 'contradicted')
            || ($adjudication === 'contradicted' && $evidenceState === 'supported')) {
            $found['adjudication_overrides_evidence'] = true;
        }
        if ($adjudication !== null && $evidenceAddedSinceAdjudication) {
            $found['evidence_added_since_adjudication'] = true;
        }
        return array_values(array_filter(self::CAVEAT_ORDER, fn ($c) => isset($found[$c])));
    }
}
