<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Adjudication\Contracts\ContradictionAdjudication;
use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ContradictionAdjudicationTest extends TestCase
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

    private function contestedClaim(User $u): array
    {
        $claims = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $claims->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
        $support = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 7));
        $against = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 8));
        $claims->linkEvidence($u->organization_id, $claim['identity'], $support['identity'], 'supports', $u->id);
        $claims->linkEvidence($u->organization_id, $claim['identity'], $against['identity'], 'contradicts', $u->id);
        return $claim;
    }

    public function test_cannot_adjudicate_a_claim_with_no_contradiction(): void
    {
        $u = $this->user('a');
        $claim = app(ClaimGraph::class)->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
        $this->expectException(\LogicException::class);
        app(ContradictionAdjudication::class)->resolve($u->organization_id, $claim['identity'], 'supported', 'Reviewed.', $u->id);
    }

    public function test_cannot_adjudicate_unknown_claim(): void
    {
        $u = $this->user('a');
        $bogus = \App\Modules\Claims\Domain\ClaimIdentity::identity($u->organization_id, 'project', 999, 'never_opened');
        $this->expectException(\RuntimeException::class);
        app(ContradictionAdjudication::class)->resolve($u->organization_id, $bogus, 'supported', 'Reviewed.', $u->id);
    }

    public function test_rejects_invalid_resolution_and_empty_rationale(): void
    {
        $u = $this->user('a');
        $claim = $this->contestedClaim($u);
        $service = app(ContradictionAdjudication::class);
        try {
            $service->resolve($u->organization_id, $claim['identity'], 'maybe', 'Reviewed.', $u->id);
            self::fail('Expected rejection of invalid resolution');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        try {
            $service->resolve($u->organization_id, $claim['identity'], 'supported', '  ', $u->id);
            self::fail('Expected rejection of empty rationale');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_resolve_contested_claim_and_read_current(): void
    {
        $u = $this->user('a');
        $claim = $this->contestedClaim($u);
        $service = app(ContradictionAdjudication::class);
        self::assertNull($service->current($u->organization_id, $claim['identity']));
        $result = $service->resolve($u->organization_id, $claim['identity'], 'supported', 'Contradicting report was retracted by its author.', $u->id);
        self::assertSame('supported', $result['resolution']);
        self::assertFalse($result['superseded']);
        self::assertSame(1, $result['claim_version']);
        $current = $service->current($u->organization_id, $claim['identity']);
        self::assertSame('supported', $current['resolution']);
    }

    public function test_revision_supersedes_prior_adjudication(): void
    {
        $u = $this->user('a');
        $claim = $this->contestedClaim($u);
        $claims = app(ClaimGraph::class);
        $service = app(ContradictionAdjudication::class);
        $service->resolve($u->organization_id, $claim['identity'], 'supported', 'Resolved as supported.', $u->id);
        $claims->revise($u->organization_id, $claim['identity'], 'Updated statement after resolution.', $u->id);
        self::assertNull($service->current($u->organization_id, $claim['identity']), 'A revision must supersede the prior adjudication');
        $history = $service->history($u->organization_id, $claim['identity']);
        self::assertCount(1, $history);
        self::assertTrue($history[0]['superseded']);
        self::assertSame(1, $history[0]['claim_version']);
    }

    public function test_history_is_chronological_with_superseded_flags(): void
    {
        $u = $this->user('a');
        $claim = $this->contestedClaim($u);
        $claims = app(ClaimGraph::class);
        $service = app(ContradictionAdjudication::class);
        $service->resolve($u->organization_id, $claim['identity'], 'unresolved', 'Needs more evidence.', $u->id);
        $claims->revise($u->organization_id, $claim['identity'], 'New statement.', $u->id);
        // Re-link evidence so the revised claim is contested again and can be re-adjudicated.
        $evidenceService = app(EvidenceProvenance::class);
        $support2 = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 9));
        $against2 = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 10));
        $claims->linkEvidence($u->organization_id, $claim['identity'], $support2['identity'], 'supports', $u->id);
        $claims->linkEvidence($u->organization_id, $claim['identity'], $against2['identity'], 'contradicts', $u->id);
        $service->resolve($u->organization_id, $claim['identity'], 'contradicted', 'New evidence settles it.', $u->id);
        $history = $service->history($u->organization_id, $claim['identity']);
        self::assertCount(2, $history);
        self::assertSame('unresolved', $history[0]['resolution']);
        self::assertTrue($history[0]['superseded']);
        self::assertSame('contradicted', $history[1]['resolution']);
        self::assertFalse($history[1]['superseded']);
    }

    public function test_resolve_remains_valid_after_revise_without_relinking_evidence(): void
    {
        $u = $this->user('a');
        $claim = $this->contestedClaim($u);
        $claims = app(ClaimGraph::class);
        $service = app(ContradictionAdjudication::class);
        $claims->revise($u->organization_id, $claim['identity'], 'Revised statement, same evidence.', $u->id);
        $result = $service->resolve($u->organization_id, $claim['identity'], 'supported', 'Still holds after revision.', $u->id);
        self::assertSame('supported', $result['resolution']);
        self::assertSame(2, $result['claim_version']);
        self::assertFalse($result['superseded']);
    }

    public function test_tenant_isolation(): void
    {
        $a = $this->user('a');
        $b = $this->user('b');
        $claim = $this->contestedClaim($a);
        self::assertSame([], app(ContradictionAdjudication::class)->history($b->organization_id, $claim['identity']));
        $this->expectException(\RuntimeException::class);
        app(ContradictionAdjudication::class)->resolve($b->organization_id, $claim['identity'], 'supported', 'Reviewed.', $b->id);
    }
}
