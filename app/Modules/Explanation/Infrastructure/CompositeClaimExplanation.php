<?php
declare(strict_types=1);

namespace App\Modules\Explanation\Infrastructure;

use App\Modules\Adjudication\Contracts\ContradictionAdjudication;
use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Explanation\Contracts\ClaimExplanation;
use App\Modules\Explanation\Domain\ExplanationComposer;
use App\Modules\Reliability\Contracts\ClaimReliability;

final class CompositeClaimExplanation implements ClaimExplanation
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
        $links = $this->claims->evidenceLinks($organizationId, $claimIdentity);
        $reliability = $this->reliability->assess($organizationId, $claimIdentity);
        if ($reliability === null) {
            throw new \LogicException('Reliability assessment unexpectedly missing for an existing claim');
        }
        $adjudication = $this->adjudication->current($organizationId, $claimIdentity);
        return ExplanationComposer::compose($claim, $links, $reliability, $adjudication);
    }
}
