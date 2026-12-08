<?php
declare(strict_types=1);

namespace App\Modules\Adjudication\Infrastructure;

use App\Modules\Adjudication\Contracts\ContradictionAdjudication;
use App\Modules\Adjudication\Domain\AdjudicationPolicy;
use App\Modules\Claims\Contracts\ClaimGraph;
use Illuminate\Support\Facades\DB;

final class DatabaseContradictionAdjudication implements ContradictionAdjudication
{
    public function __construct(private ClaimGraph $claims)
    {
    }

    public function resolve(int $organizationId, string $claimIdentity, string $resolution, string $rationale, int $resolvedBy): array
    {
        if (!AdjudicationPolicy::isValidResolution($resolution)) {
            throw new \InvalidArgumentException('Unsupported adjudication resolution');
        }
        $rationale = trim($rationale);
        if ($rationale === '' || mb_strlen($rationale) > 2000) {
            throw new \InvalidArgumentException('Invalid adjudication rationale');
        }
        return DB::transaction(function () use ($organizationId, $claimIdentity, $resolution, $rationale, $resolvedBy) {
            $claim = $this->claims->find($organizationId, $claimIdentity);
            if (!$claim) {
                throw new \RuntimeException('Claim not found');
            }
            if (!AdjudicationPolicy::isAdjudicable($claim['evidence_state'])) {
                throw new \LogicException('Claim has no current contradiction to adjudicate');
            }
            $claimId = $this->claims->rowId($organizationId, $claimIdentity);
            $now = now()->utc();
            DB::table('claim_adjudications')->insert([
                'claim_id' => $claimId, 'organization_id' => $organizationId,
                'claim_version' => $claim['version'], 'resolution' => $resolution,
                'rationale' => $rationale, 'resolved_by' => $resolvedBy, 'resolved_at' => $now,
            ]);
            return $this->current($organizationId, $claimIdentity);
        });
    }

    public function current(int $organizationId, string $claimIdentity): ?array
    {
        $claim = $this->claims->find($organizationId, $claimIdentity);
        if (!$claim) {
            return null;
        }
        $claimId = $this->claims->rowId($organizationId, $claimIdentity);
        $row = DB::table('claim_adjudications')->where('organization_id', $organizationId)->where('claim_id', $claimId)
            ->where('claim_version', $claim['version'])->orderByDesc('id')->first();
        return $row ? $this->hydrate($row, false) : null;
    }

    public function history(int $organizationId, string $claimIdentity): array
    {
        $claim = $this->claims->find($organizationId, $claimIdentity);
        if (!$claim) {
            return [];
        }
        $claimId = $this->claims->rowId($organizationId, $claimIdentity);
        return DB::table('claim_adjudications')->where('organization_id', $organizationId)->where('claim_id', $claimId)->orderBy('id')
            ->get()->map(fn ($row) => $this->hydrate($row, (int) $row->claim_version !== $claim['version']))->all();
    }

    private function hydrate(object $row, bool $superseded): array
    {
        return [
            'resolution' => $row->resolution, 'rationale' => $row->rationale,
            'claim_version' => (int) $row->claim_version, 'resolved_by' => $row->resolved_by === null ? null : (int) $row->resolved_by,
            'resolved_at' => (string) $row->resolved_at, 'superseded' => $superseded,
        ];
    }
}
