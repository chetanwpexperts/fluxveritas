<?php
declare(strict_types=1);

namespace App\Modules\Claims\Infrastructure;

use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Claims\Domain\ClaimIdentity;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use Illuminate\Support\Facades\DB;

final class DatabaseClaimGraph implements ClaimGraph
{
    private const RELATIONSHIPS = ['supports', 'contradicts', 'insufficient'];

    public function __construct(private EvidenceProvenance $evidence)
    {
    }

    public function open(int $organizationId, string $subjectType, int $subjectId, string $claimKey, string $statement, int $createdBy): array
    {
        $identity = ClaimIdentity::identity($organizationId, $subjectType, $subjectId, $claimKey);
        $statement = $this->validatedStatement($statement);
        return DB::transaction(function () use ($organizationId, $subjectType, $subjectId, $claimKey, $statement, $createdBy, $identity) {
            $now = now()->utc();
            DB::table('claims')->insertOrIgnore([
                'organization_id' => $organizationId, 'identity' => $identity,
                'identity_version' => ClaimIdentity::VERSION, 'subject_type' => $subjectType,
                'subject_id' => $subjectId, 'claim_key' => $claimKey, 'version' => 1,
                'statement' => $statement, 'status' => 'open', 'created_by' => $createdBy,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $row = $this->lockedRow($organizationId, $identity);
            if (!$row) {
                throw new \LogicException('Claim creation failed to persist');
            }
            return $this->hydrate($row);
        });
    }

    public function revise(int $organizationId, string $identity, string $statement, int $changedBy): array
    {
        $statement = $this->validatedStatement($statement);
        return DB::transaction(function () use ($organizationId, $identity, $statement, $changedBy) {
            $row = $this->lockedRow($organizationId, $identity);
            if (!$row) {
                throw new \RuntimeException('Claim not found');
            }
            if ($row->status === 'retracted') {
                throw new \LogicException('Cannot revise a retracted claim');
            }
            $now = now()->utc();
            DB::table('claim_revisions')->insert([
                'claim_id' => $row->id, 'organization_id' => $organizationId,
                'version' => $row->version, 'statement' => $row->statement,
                'changed_by' => $changedBy, 'changed_at' => $now,
            ]);
            DB::table('claims')->where('id', $row->id)->update([
                'version' => $row->version + 1, 'statement' => $statement, 'updated_at' => $now,
            ]);
            return $this->hydrate($this->lockedRow($organizationId, $identity));
        });
    }

    public function linkEvidence(int $organizationId, string $identity, string $evidenceIdentity, string $relationship, int $createdBy): array
    {
        if (!in_array($relationship, self::RELATIONSHIPS, true)) {
            throw new \InvalidArgumentException('Unsupported evidence relationship');
        }
        return DB::transaction(function () use ($organizationId, $identity, $evidenceIdentity, $relationship, $createdBy) {
            $row = $this->lockedRow($organizationId, $identity);
            if (!$row) {
                throw new \RuntimeException('Claim not found');
            }
            if ($row->status === 'retracted') {
                throw new \LogicException('Cannot attach evidence to a retracted claim');
            }
            if (!$this->evidence->find($organizationId, $evidenceIdentity)) {
                throw new \RuntimeException('Evidence not found for this organization');
            }
            DB::table('claim_evidence_links')->insertOrIgnore([
                'claim_id' => $row->id, 'organization_id' => $organizationId,
                'evidence_identity' => $evidenceIdentity, 'relationship' => $relationship,
                'created_by' => $createdBy, 'created_at' => now()->utc(),
            ]);
            return $this->hydrate($row);
        });
    }

    public function retract(int $organizationId, string $identity, int $changedBy): array
    {
        return DB::transaction(function () use ($organizationId, $identity, $changedBy) {
            $row = $this->lockedRow($organizationId, $identity);
            if (!$row) {
                throw new \RuntimeException('Claim not found');
            }
            if ($row->status === 'retracted') {
                throw new \LogicException('Claim already retracted');
            }
            DB::table('claims')->where('id', $row->id)->update(['status' => 'retracted', 'updated_at' => now()->utc()]);
            return $this->hydrate($this->lockedRow($organizationId, $identity));
        });
    }

    public function find(int $organizationId, string $identity): ?array
    {
        $row = $this->row($organizationId, $identity);
        return $row ? $this->hydrate($row) : null;
    }

    public function evidenceLinks(int $organizationId, string $identity): array
    {
        $row = $this->row($organizationId, $identity);
        if (!$row) {
            return [];
        }
        return DB::table('claim_evidence_links')->where('claim_id', $row->id)->orderBy('id')
            ->get(['evidence_identity', 'relationship', 'created_at'])
            ->map(fn ($r) => ['evidence_identity' => $r->evidence_identity, 'relationship' => $r->relationship, 'created_at' => $r->created_at])
            ->all();
    }

    public function rowId(int $organizationId, string $identity): ?int
    {
        $row = $this->row($organizationId, $identity);
        return $row ? (int) $row->id : null;
    }

    private function validatedStatement(string $statement): string
    {
        $statement = trim($statement);
        if ($statement === '' || mb_strlen($statement) > 2000) {
            throw new \InvalidArgumentException('Invalid claim statement');
        }
        return $statement;
    }

    private function row(int $organizationId, string $identity): ?object
    {
        if ($organizationId < 1 || !preg_match('/\A[a-f0-9]{64}\z/', $identity)) {
            throw new \InvalidArgumentException('Invalid claim lookup');
        }
        return DB::table('claims')->where('organization_id', $organizationId)->where('identity', $identity)->first();
    }

    private function lockedRow(int $organizationId, string $identity): ?object
    {
        if ($organizationId < 1 || !preg_match('/\A[a-f0-9]{64}\z/', $identity)) {
            throw new \InvalidArgumentException('Invalid claim lookup');
        }
        return DB::table('claims')->where('organization_id', $organizationId)->where('identity', $identity)->lockForUpdate()->first();
    }

    private function hydrate(object $row): array
    {
        $expected = ClaimIdentity::identity($row->organization_id, $row->subject_type, (int) $row->subject_id, $row->claim_key);
        if (!hash_equals($expected, $row->identity) || (int) $row->identity_version !== ClaimIdentity::VERSION) {
            throw new \LogicException('Claim identity integrity mismatch');
        }
        $counts = ['supports' => 0, 'contradicts' => 0, 'insufficient' => 0];
        foreach (DB::table('claim_evidence_links')->where('claim_id', $row->id)
            ->selectRaw('relationship, count(*) as c')->groupBy('relationship')->get() as $group) {
            $counts[$group->relationship] = (int) $group->c;
        }
        $evidenceState = match (true) {
            $counts['supports'] > 0 && $counts['contradicts'] > 0 => 'contested',
            $counts['contradicts'] > 0 => 'contradicted',
            $counts['supports'] > 0 => 'supported',
            default => 'insufficient',
        };
        $revisions = DB::table('claim_revisions')->where('claim_id', $row->id)->orderBy('version')
            ->get(['version', 'statement', 'changed_at'])->map(fn ($r) => [
                'version' => (int) $r->version, 'statement' => $r->statement, 'changed_at' => $r->changed_at,
            ])->all();
        return [
            'identity' => $row->identity, 'identity_version' => (int) $row->identity_version,
            'subject_type' => $row->subject_type, 'subject_id' => (int) $row->subject_id,
            'claim_key' => $row->claim_key, 'version' => (int) $row->version,
            'statement' => $row->statement, 'status' => $row->status,
            'evidence_state' => $evidenceState, 'evidence_counts' => $counts,
            'revisions' => $revisions, 'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
        ];
    }
}
