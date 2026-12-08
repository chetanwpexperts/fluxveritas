<?php
declare(strict_types=1);

namespace App\Modules\Temporal\Domain;

final class TemporalReconstruction
{
    public const VERSION = 1;

    /** Mirrors Reliability's 30-day freshness window; defined independently here
     * because Domain layers cannot depend on another module's Domain. */
    public const FRESHNESS_WINDOW_DAYS = 30;

    /**
     * Which statement/version was in effect at $asOf, from the claim's full
     * revision history. $revisions must be ascending by version, each entry
     * ['version'=>int,'statement'=>string,'changed_at'=>\DateTimeImmutable]
     * (a revision row records the statement that was active up until changed_at,
     * when the next version took over). Returns null if $asOf predates the
     * claim's own creation - there is nothing to reconstruct that far back.
     */
    public static function versionInEffect(
        int $currentVersion,
        string $currentStatement,
        array $revisions,
        \DateTimeImmutable $createdAt,
        \DateTimeImmutable $asOf
    ): ?array {
        if ($asOf < $createdAt) {
            return null;
        }
        foreach ($revisions as $revision) {
            if ($asOf < $revision['changed_at']) {
                return ['version' => $revision['version'], 'statement' => $revision['statement']];
            }
        }
        return ['version' => $currentVersion, 'statement' => $currentStatement];
    }

    /**
     * Recomputes evidence_state/evidence_counts from only the evidence
     * relationships that existed as of a point in time - the same categorical
     * rule Truth-02 applies to the live graph, applied to a historical slice.
     */
    public static function evidenceStateAsOf(array $relationshipsAsOf): array
    {
        $counts = ['supports' => 0, 'contradicts' => 0, 'insufficient' => 0];
        foreach ($relationshipsAsOf as $relationship) {
            if (!array_key_exists($relationship, $counts)) {
                throw new \InvalidArgumentException('Unknown evidence relationship');
            }
            $counts[$relationship]++;
        }
        $evidenceState = match (true) {
            $counts['supports'] > 0 && $counts['contradicts'] > 0 => 'contested',
            $counts['contradicts'] > 0 => 'contradicted',
            $counts['supports'] > 0 => 'supported',
            default => 'insufficient',
        };
        return ['evidence_state' => $evidenceState, 'evidence_counts' => $counts];
    }

    /** Freshness of the evidence available as of $asOf, measured relative to $asOf - never "now". */
    public static function freshnessAsOf(?\DateTimeImmutable $mostRecentCapturedAt, \DateTimeImmutable $asOf): string
    {
        if ($mostRecentCapturedAt === null) {
            return 'unknown';
        }
        if ($mostRecentCapturedAt > $asOf) {
            throw new \InvalidArgumentException('Evidence cannot be captured after the point being reconstructed');
        }
        $ageDays = $mostRecentCapturedAt->diff($asOf)->days;
        return $ageDays <= self::FRESHNESS_WINDOW_DAYS ? 'current' : 'stale';
    }
}
