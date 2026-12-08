<?php
declare(strict_types=1);

namespace App\Modules\Temporal\Infrastructure;

use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use App\Modules\Temporal\Contracts\HistoricalTruth;
use App\Modules\Temporal\Domain\TemporalReconstruction;

final class DatabaseHistoricalTruth implements HistoricalTruth
{
    public function __construct(private ClaimGraph $claims, private EvidenceProvenance $evidence)
    {
    }

    public function asOf(int $organizationId, string $claimIdentity, \DateTimeImmutable $asOf): ?array
    {
        $claim = $this->claims->find($organizationId, $claimIdentity);
        if (!$claim) {
            return null;
        }
        $asOf = $asOf->setTimezone(new \DateTimeZone('UTC'));
        $createdAt = $this->parse($claim['created_at']);
        $revisions = array_map(fn ($r) => [
            'version' => $r['version'], 'statement' => $r['statement'], 'changed_at' => $this->parse($r['changed_at']),
        ], $claim['revisions']);
        $inEffect = TemporalReconstruction::versionInEffect($claim['version'], $claim['statement'], $revisions, $createdAt, $asOf);
        if ($inEffect === null) {
            return [
                'claim_identity' => $claimIdentity, 'as_of' => $asOf->format('Y-m-d\TH:i:s\Z'),
                'existed' => false, 'policy_version' => TemporalReconstruction::VERSION,
            ];
        }
        $linksAsOf = array_values(array_filter(
            $this->claims->evidenceLinks($organizationId, $claimIdentity),
            fn ($link) => $this->parse($link['created_at']) <= $asOf,
        ));
        $state = TemporalReconstruction::evidenceStateAsOf(array_map(fn ($link) => $link['relationship'], $linksAsOf));
        $mostRecentCapturedAt = null;
        foreach ($linksAsOf as $link) {
            $snapshot = $this->evidence->find($organizationId, $link['evidence_identity']);
            if (!$snapshot) {
                continue;
            }
            $captured = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s\Z', $snapshot['captured_at'], new \DateTimeZone('UTC'));
            if ($captured !== false && ($mostRecentCapturedAt === null || $captured > $mostRecentCapturedAt)) {
                $mostRecentCapturedAt = $captured;
            }
        }
        return [
            'claim_identity' => $claimIdentity, 'as_of' => $asOf->format('Y-m-d\TH:i:s\Z'),
            'existed' => true, 'policy_version' => TemporalReconstruction::VERSION,
            'version_in_effect' => $inEffect['version'], 'statement' => $inEffect['statement'],
            'evidence_state' => $state['evidence_state'], 'evidence_counts' => $state['evidence_counts'],
            'freshness' => TemporalReconstruction::freshnessAsOf($mostRecentCapturedAt, $asOf),
            'freshness_window_days' => TemporalReconstruction::FRESHNESS_WINDOW_DAYS,
        ];
    }

    private function parse(string $value): \DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));
        if ($parsed === false) {
            throw new \RuntimeException('Unparseable stored timestamp: '.$value);
        }
        return $parsed;
    }
}
