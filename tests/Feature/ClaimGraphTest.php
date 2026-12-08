<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ClaimGraphTest extends TestCase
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

    private function event(int $org, int $subjectId = 7): int
    {
        return DB::table('business_events')->insertGetId([
            'organization_id' => $org, 'event_type' => 'rule.alert.created', 'subject_id' => $subjectId,
            'schema_version' => 1, 'occurred_at' => '2026-12-08 01:02:03',
        ]);
    }

    public function test_open_is_idempotent_and_tenant_scoped(): void
    {
        $a = $this->user('a');
        $b = $this->user('b');
        $graph = app(ClaimGraph::class);
        $claim = $graph->open($a->organization_id, 'project', 5, 'delivery_risk', 'At risk of slipping.', $a->id);
        self::assertSame('open', $claim['status']);
        self::assertSame('insufficient', $claim['evidence_state']);
        self::assertSame(1, $claim['version']);
        $again = $graph->open($a->organization_id, 'project', 5, 'delivery_risk', 'A different statement text.', $a->id);
        self::assertSame($claim, $again, 'Re-opening the same identity must not create a second claim or overwrite the statement');
        $this->assertDatabaseCount('claims', 1);
        self::assertNull($graph->find($b->organization_id, $claim['identity']));
    }

    public function test_duplicate_evidence_is_not_double_counted(): void
    {
        $u = $this->user('a');
        $claimGraph = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $claimGraph->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk of slipping.', $u->id);
        $evidence = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id));
        $claimGraph->linkEvidence($u->organization_id, $claim['identity'], $evidence['identity'], 'supports', $u->id);
        $result = $claimGraph->linkEvidence($u->organization_id, $claim['identity'], $evidence['identity'], 'supports', $u->id);
        self::assertSame(['supports' => 1, 'contradicts' => 0, 'insufficient' => 0], $result['evidence_counts']);
        self::assertSame('supported', $result['evidence_state']);
        $this->assertDatabaseCount('claim_evidence_links', 1);
    }

    public function test_contested_when_both_supporting_and_contradicting_evidence_exist(): void
    {
        $u = $this->user('a');
        $claimGraph = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $claimGraph->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk of slipping.', $u->id);
        $support = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 7));
        $against = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 8));
        $claimGraph->linkEvidence($u->organization_id, $claim['identity'], $support['identity'], 'supports', $u->id);
        $result = $claimGraph->linkEvidence($u->organization_id, $claim['identity'], $against['identity'], 'contradicts', $u->id);
        self::assertSame('contested', $result['evidence_state']);
    }

    public function test_linking_evidence_from_another_organization_is_rejected(): void
    {
        $a = $this->user('a');
        $b = $this->user('b');
        $claimGraph = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $claimGraph->open($a->organization_id, 'project', 5, 'delivery_risk', 'At risk of slipping.', $a->id);
        $foreignEvidence = $evidenceService->captureBusinessEvent($b->organization_id, $this->event($b->organization_id));
        $this->expectException(\RuntimeException::class);
        $claimGraph->linkEvidence($a->organization_id, $claim['identity'], $foreignEvidence['identity'], 'supports', $a->id);
    }

    public function test_revise_preserves_history_and_bumps_version(): void
    {
        $u = $this->user('a');
        $graph = app(ClaimGraph::class);
        $claim = $graph->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk of slipping.', $u->id);
        $revised = $graph->revise($u->organization_id, $claim['identity'], 'Risk resolved after scope cut.', $u->id);
        self::assertSame(2, $revised['version']);
        self::assertSame('Risk resolved after scope cut.', $revised['statement']);
        self::assertCount(1, $revised['revisions']);
        self::assertSame('At risk of slipping.', $revised['revisions'][0]['statement']);
        self::assertSame(1, $revised['revisions'][0]['version']);
    }

    public function test_retracted_claim_rejects_further_revision_and_evidence(): void
    {
        $u = $this->user('a');
        $graph = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $graph->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk of slipping.', $u->id);
        $retracted = $graph->retract($u->organization_id, $claim['identity'], $u->id);
        self::assertSame('retracted', $retracted['status']);
        $evidence = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id));
        $this->expectException(\LogicException::class);
        $graph->linkEvidence($u->organization_id, $claim['identity'], $evidence['identity'], 'supports', $u->id);
    }

    public function test_retracting_twice_fails_closed(): void
    {
        $u = $this->user('a');
        $graph = app(ClaimGraph::class);
        $claim = $graph->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk of slipping.', $u->id);
        $graph->retract($u->organization_id, $claim['identity'], $u->id);
        $this->expectException(\LogicException::class);
        $graph->retract($u->organization_id, $claim['identity'], $u->id);
    }

    public function test_find_missing_identity_returns_null(): void
    {
        $u = $this->user('a');
        $bogus = \App\Modules\Claims\Domain\ClaimIdentity::identity($u->organization_id, 'project', 999, 'never_opened');
        self::assertNull(app(ClaimGraph::class)->find($u->organization_id, $bogus));
    }

    public function test_evidence_links_lists_entries_in_insertion_order_and_is_empty_for_unknown_claim(): void
    {
        $u = $this->user('a');
        $graph = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $graph->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk of slipping.', $u->id);
        self::assertSame([], $graph->evidenceLinks($u->organization_id, $claim['identity']));
        $first = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 7));
        $second = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 8));
        $graph->linkEvidence($u->organization_id, $claim['identity'], $first['identity'], 'supports', $u->id);
        $graph->linkEvidence($u->organization_id, $claim['identity'], $second['identity'], 'contradicts', $u->id);
        $links = $graph->evidenceLinks($u->organization_id, $claim['identity']);
        self::assertCount(2, $links);
        self::assertSame($first['identity'], $links[0]['evidence_identity']);
        self::assertSame('supports', $links[0]['relationship']);
        self::assertSame($second['identity'], $links[1]['evidence_identity']);
        self::assertSame('contradicts', $links[1]['relationship']);
        $bogus = \App\Modules\Claims\Domain\ClaimIdentity::identity($u->organization_id, 'project', 999, 'never_opened');
        self::assertSame([], $graph->evidenceLinks($u->organization_id, $bogus));
    }

    public function test_row_id_is_stable_tenant_scoped_and_null_for_unknown(): void
    {
        $a = $this->user('a');
        $b = $this->user('b');
        $graph = app(ClaimGraph::class);
        $claim = $graph->open($a->organization_id, 'project', 5, 'delivery_risk', 'At risk of slipping.', $a->id);
        $id = $graph->rowId($a->organization_id, $claim['identity']);
        self::assertIsInt($id);
        self::assertSame($id, $graph->rowId($a->organization_id, $claim['identity']));
        self::assertNull($graph->rowId($b->organization_id, $claim['identity']));
        $bogus = \App\Modules\Claims\Domain\ClaimIdentity::identity($a->organization_id, 'project', 999, 'never_opened');
        self::assertNull($graph->rowId($a->organization_id, $bogus));
    }
}
