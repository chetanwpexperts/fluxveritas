<?php
declare(strict_types=1);

namespace App\Modules\Reliability\Infrastructure;

use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use App\Modules\Reliability\Contracts\ClaimReliability;
use App\Modules\Reliability\Domain\ReliabilityPolicy;

final class DatabaseClaimReliability implements ClaimReliability
{
    public function __construct(private ClaimGraph $claims, private EvidenceProvenance $evidence)
    {
    }

    public function assess(int $organizationId, string $claimIdentity): ?array
    {
        $claim = $this->claims->find($organizationId, $claimIdentity);
        if (!$claim) {
            return null;
        }
        $links = $this->claims->evidenceLinks($organizationId, $claimIdentity);
        $supportingIdentities = [];
        $mostRecentCapturedAt = null;
        foreach ($links as $link) {
            if ($link['relationship'] === 'supports') {
                $supportingIdentities[$link['evidence_identity']] = true;
            }
            $snapshot = $this->evidence->find($organizationId, $link['evidence_identity']);
            if (!$snapshot) {
                // The evidence was validated to exist at link time (Truth-02); a later
                // miss here is unexpected but must not corrupt the assessment with a
                // guessed timestamp, so it is simply excluded from the freshness window.
                continue;
            }
            $captured = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s\Z', $snapshot['captured_at'], new \DateTimeZone('UTC'));
            if ($captured !== false && ($mostRecentCapturedAt === null || $captured > $mostRecentCapturedAt)) {
                $mostRecentCapturedAt = $captured;
            }
        }
        $now = \DateTimeImmutable::createFromInterface(now()->utc());
        return [
            'claim_identity' => $claimIdentity,
            'policy_version' => ReliabilityPolicy::VERSION,
            'evidence_state' => $claim['evidence_state'],
            'evidence_counts' => $claim['evidence_counts'],
            'coverage' => ReliabilityPolicy::coverage(count($supportingIdentities)),
            'freshness' => ReliabilityPolicy::freshness($mostRecentCapturedAt, $now),
            'freshness_window_days' => ReliabilityPolicy::FRESHNESS_WINDOW_DAYS,
            'verification_state' => ReliabilityPolicy::verificationState($links !== []),
            'historical_reliability' => 'insufficient_data',
            'generated_at' => $now->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
