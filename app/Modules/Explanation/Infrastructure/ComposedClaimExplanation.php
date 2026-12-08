<?php
declare(strict_types=1);

namespace App\Modules\Explanation\Infrastructure;

use App\Modules\Adjudication\Contracts\ContradictionAdjudication;
use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Explanation\Contracts\ClaimExplanation;
use App\Modules\Explanation\Domain\ExplanationPolicy;
use App\Modules\Reliability\Contracts\ClaimReliability;
use Illuminate\Support\Carbon;

final class ComposedClaimExplanation implements ClaimExplanation
{
    public function __construct(
        private ClaimGraph $claims,
        private ClaimReliability $reliability,
        private ContradictionAdjudication $adjudication,
    ) {
    }

    public function explain(int $organizationId, string $claimIdentity): ?array
    {
        $claim = $this->claims->find($organizationId, $claimIdentity);
        if (!$claim) {
            return null;
        }
        $assessment = $this->reliability->assess($organizationId, $claimIdentity);
        if (!$assessment) {
            return null;
        }
        $links = $this->claims->evidenceLinks($organizationId, $claimIdentity);
        $adjudication = $this->adjudication->current($organizationId, $claimIdentity);
        $resolution = $adjudication['resolution'] ?? null;

        $addedSince = false;
        if ($adjudication !== null) {
            $resolvedAt = Carbon::parse($adjudication['resolved_at'], 'UTC');
            foreach ($links as $link) {
                if (Carbon::parse((string) $link['created_at'], 'UTC')->greaterThan($resolvedAt)) {
                    $addedSince = true;
                    break;
                }
            }
        }

        $reasons = ExplanationPolicy::evidenceReasons($links);
        if ($adjudication !== null) {
            array_unshift($reasons, [
                'code' => 'human_adjudication',
                'resolution' => $adjudication['resolution'],
                'rationale' => $adjudication['rationale'],
                'claim_version' => $adjudication['claim_version'],
                'resolved_at' => $adjudication['resolved_at'],
            ]);
        }

        return [
            'claim_identity' => $claimIdentity,
            'policy_version' => ExplanationPolicy::VERSION,
            'statement' => $claim['statement'],
            'version' => $claim['version'],
            'status' => $claim['status'],
            ...ExplanationPolicy::conclusion($claim['status'], $claim['evidence_state'], $resolution),
            'reasons' => $reasons,
            'caveats' => ExplanationPolicy::caveats(
                $links !== [],
                $assessment['coverage'],
                $assessment['freshness'],
                $assessment['verification_state'],
                $assessment['historical_reliability'],
                $claim['evidence_state'],
                $resolution,
                $addedSince,
            ),
            'inputs' => [
                'evidence_state' => $claim['evidence_state'],
                'evidence_counts' => $claim['evidence_counts'],
                'coverage' => $assessment['coverage'],
                'freshness' => $assessment['freshness'],
                'verification_state' => $assessment['verification_state'],
                'historical_reliability' => $assessment['historical_reliability'],
                'reliability_policy_version' => $assessment['policy_version'],
            ],
            'generated_at' => $assessment['generated_at'],
        ];
    }
}
