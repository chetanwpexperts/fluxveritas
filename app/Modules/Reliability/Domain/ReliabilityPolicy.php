<?php
declare(strict_types=1);

namespace App\Modules\Reliability\Domain;

/**
 * Pure, documented heuristic formulas for Truth-03. These are deliberately
 * coarse categorical states, not calibrated probabilities or invented
 * confidence percentages: nothing here claims statistical validation.
 */
final class ReliabilityPolicy
{
    public const VERSION = 1;

    /** Evidence captured within this many days of "now" is considered current. */
    public const FRESHNESS_WINDOW_DAYS = 30;

    /** Distinct supporting evidence identities at or above this count count as multi-source. */
    public const MULTI_SOURCE_THRESHOLD = 2;

    /**
     * 'insufficient': no distinct supporting evidence.
     * 'single_source': exactly one distinct supporting evidence identity.
     * 'multi_source': two or more distinct supporting evidence identities.
     * This counts identities, not links, so re-linking the same evidence never inflates coverage.
     */
    public static function coverage(int $distinctSupportingEvidenceCount): string
    {
        if ($distinctSupportingEvidenceCount < 0) {
            throw new \InvalidArgumentException('Count cannot be negative');
        }
        return match (true) {
            $distinctSupportingEvidenceCount >= self::MULTI_SOURCE_THRESHOLD => 'multi_source',
            $distinctSupportingEvidenceCount === 1 => 'single_source',
            default => 'insufficient',
        };
    }

    /**
     * 'unknown': no evidence linked at all.
     * 'current': the most recently captured linked evidence is within FRESHNESS_WINDOW_DAYS of now.
     * 'stale': the most recently captured linked evidence is older than that window.
     * This measures when evidence was captured into this system, not when the underlying
     * business event occurred (that distinction belongs to Truth-05: temporal truth).
     */
    public static function freshness(?\DateTimeImmutable $mostRecentCapturedAt, \DateTimeImmutable $now): string
    {
        if ($mostRecentCapturedAt === null) {
            return 'unknown';
        }
        if ($mostRecentCapturedAt > $now) {
            throw new \InvalidArgumentException('Capture time cannot be in the future');
        }
        $ageDays = $mostRecentCapturedAt->diff($now)->days;
        return $ageDays <= self::FRESHNESS_WINDOW_DAYS ? 'current' : 'stale';
    }

    /**
     * 'unknown': no evidence linked at all, so there is nothing to characterize.
     * 'not_independently_verified': every evidence snapshot captured by this system is
     * explicitly an unverified recorded observation (see Truth-01); no automated or
     * third-party verification pipeline exists yet, so this value never varies today.
     * It is kept as an explicit, named state rather than omitted, so a future verification
     * increment has a place to report real verified evidence without a silent schema change.
     */
    public static function verificationState(bool $hasAnyLinkedEvidence): string
    {
        return $hasAnyLinkedEvidence ? 'not_independently_verified' : 'unknown';
    }
}
