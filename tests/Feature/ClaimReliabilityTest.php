<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use App\Modules\Reliability\Contracts\ClaimReliability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ClaimReliabilityTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $slug): User
    {
        $org = Organization::create(['name' => $slug, 'slug' => $slug]);
        $u = new User(['name' => $slug, 'email' => $slug.'@example.com', 'password' => 'secure-password-123']);
        $u->organization_id = $org->id;
        $u->role = 'owner';
        $u->is_active = true;
        $u->save();
        return $u;
    }

    private function event(int $org, int $subjectId): int
    {
        return DB::table('business_events')->insertGetId([
            'organization_id' => $org, 'event_type' => 'rule.alert.created', 'subject_id' => $subjectId,
            'schema_version' => 1, 'occurred_at' => '2026-12-08 01:02:03',
        ]);
    }

    public function test_missing_claim_returns_null(): void
    {
        $u = $this->user('a');
        $bogus = \App\Modules\Claims\Domain\ClaimIdentity::identity($u->organization_id, 'project', 999, 'never_opened');
        self::assertNull(app(ClaimReliability::class)->assess($u->organization_id, $bogus));
    }

    public function test_claim_with_no_evidence_is_insufficient_and_unknown(): void
    {
        $u = $this->user('a');
        $claim = app(ClaimGraph::class)->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
        $result = app(ClaimReliability::class)->assess($u->organization_id, $claim['identity']);
        self::assertSame('insufficient', $result['coverage']);
        self::assertSame('unknown', $result['freshness']);
        self::assertSame('unknown', $result['verification_state']);
        self::assertSame('insufficient_data', $result['historical_reliability']);
    }

    public function test_single_fresh_supporting_evidence(): void
    {
        $u = $this->user('a');
        $claimGraph = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $claimGraph->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
        $evidence = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 7));
        $claimGraph->linkEvidence($u->organization_id, $claim['identity'], $evidence['identity'], 'supports', $u->id);
        $result = app(ClaimReliability::class)->assess($u->organization_id, $claim['identity']);
        self::assertSame('single_source', $result['coverage']);
        self::assertSame('current', $result['freshness']);
        self::assertSame('not_independently_verified', $result['verification_state']);
    }

    public function test_multi_source_coverage_counts_distinct_evidence_not_links(): void
    {
        $u = $this->user('a');
        $claimGraph = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $claimGraph->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
        $a = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 7));
        $b = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 8));
        $claimGraph->linkEvidence($u->organization_id, $claim['identity'], $a['identity'], 'supports', $u->id);
        $claimGraph->linkEvidence($u->organization_id, $claim['identity'], $a['identity'], 'supports', $u->id);
        $claimGraph->linkEvidence($u->organization_id, $claim['identity'], $b['identity'], 'supports', $u->id);
        $result = app(ClaimReliability::class)->assess($u->organization_id, $claim['identity']);
        self::assertSame('multi_source', $result['coverage']);
    }

    public function test_stale_evidence_is_reported_as_stale(): void
    {
        $u = $this->user('a');
        $claimGraph = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $claimGraph->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
        $evidence = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 7));
        $claimGraph->linkEvidence($u->organization_id, $claim['identity'], $evidence['identity'], 'supports', $u->id);
        DB::table('evidence_provenance')->where('organization_id', $u->organization_id)
            ->update(['captured_at' => now()->utc()->subDays(45)->format('Y-m-d\TH:i:s\Z')]);
        $result = app(ClaimReliability::class)->assess($u->organization_id, $claim['identity']);
        self::assertSame('stale', $result['freshness']);
    }

    public function test_freshness_uses_most_recent_of_multiple_linked_evidence(): void
    {
        $u = $this->user('a');
        $claimGraph = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $claimGraph->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
        $old = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 7));
        $fresh = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 8));
        $claimGraph->linkEvidence($u->organization_id, $claim['identity'], $old['identity'], 'supports', $u->id);
        $claimGraph->linkEvidence($u->organization_id, $claim['identity'], $fresh['identity'], 'supports', $u->id);
        DB::table('evidence_provenance')->where('identity', $old['identity'])
            ->update(['captured_at' => now()->utc()->subDays(90)->format('Y-m-d\TH:i:s\Z')]);
        $result = app(ClaimReliability::class)->assess($u->organization_id, $claim['identity']);
        self::assertSame('current', $result['freshness']);
    }

    public function test_tenant_isolation(): void
    {
        $a = $this->user('a');
        $b = $this->user('b');
        $claim = app(ClaimGraph::class)->open($a->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $a->id);
        self::assertNull(app(ClaimReliability::class)->assess($b->organization_id, $claim['identity']));
    }
}
