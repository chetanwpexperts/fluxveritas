<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Adjudication\Contracts\ContradictionAdjudication;
use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Claims\Domain\ClaimIdentity;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use App\Modules\Explanation\Contracts\ClaimExplanation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ClaimExplanationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-08T09:00:00Z'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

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

    private function link(User $u, string $claimIdentity, int $subjectId, string $relationship): string
    {
        $eventId = DB::table('business_events')->insertGetId([
            'organization_id' => $u->organization_id, 'event_type' => 'rule.alert.created', 'subject_id' => $subjectId,
            'schema_version' => 1, 'occurred_at' => '2026-12-08 01:02:03',
        ]);
        $snapshot = app(EvidenceProvenance::class)->captureBusinessEvent($u->organization_id, $eventId);
        app(ClaimGraph::class)->linkEvidence($u->organization_id, $claimIdentity, $snapshot['identity'], $relationship, $u->id);
        return $snapshot['identity'];
    }

    private function claim(User $u): array
    {
        return app(ClaimGraph::class)->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
    }

    public function test_unknown_claim_returns_null(): void
    {
        $u = $this->user('a');
        $bogus = ClaimIdentity::identity($u->organization_id, 'project', 999, 'never_opened');
        self::assertNull(app(ClaimExplanation::class)->explain($u->organization_id, $bogus));
    }

    public function test_claim_without_evidence_explains_the_gap(): void
    {
        $u = $this->user('a');
        $claim = $this->claim($u);
        $result = app(ClaimExplanation::class)->explain($u->organization_id, $claim['identity']);
        self::assertSame('insufficient_evidence', $result['conclusion']);
        self::assertSame('evidence', $result['basis']);
        self::assertSame([], $result['reasons']);
        self::assertSame(['no_evidence', 'historical_reliability_unavailable'], $result['caveats']);
        self::assertSame('At risk.', $result['statement']);
    }

    public function test_single_source_support_cites_its_evidence_and_caveats(): void
    {
        $u = $this->user('a');
        $claim = $this->claim($u);
        $evidence = $this->link($u, $claim['identity'], 7, 'supports');
        $result = app(ClaimExplanation::class)->explain($u->organization_id, $claim['identity']);
        self::assertSame('supported_by_evidence', $result['conclusion']);
        self::assertSame([['code' => 'supporting_evidence', 'evidence' => [$evidence]]], $result['reasons']);
        self::assertSame(['single_source', 'not_independently_verified', 'historical_reliability_unavailable'], $result['caveats']);
        self::assertSame('single_source', $result['inputs']['coverage']);
        self::assertSame('current', $result['inputs']['freshness']);
    }

    public function test_contested_claim_awaits_review_and_lists_both_sides(): void
    {
        $u = $this->user('a');
        $claim = $this->claim($u);
        $for = $this->link($u, $claim['identity'], 7, 'supports');
        $against = $this->link($u, $claim['identity'], 8, 'contradicts');
        $result = app(ClaimExplanation::class)->explain($u->organization_id, $claim['identity']);
        self::assertSame('contested_awaiting_review', $result['conclusion']);
        self::assertSame([
            ['code' => 'supporting_evidence', 'evidence' => [$for]],
            ['code' => 'contradicting_evidence', 'evidence' => [$against]],
        ], $result['reasons']);
    }

    public function test_adjudication_becomes_the_basis_and_overrides_are_flagged(): void
    {
        $u = $this->user('a');
        $claim = $this->claim($u);
        $this->link($u, $claim['identity'], 8, 'contradicts');
        app(ContradictionAdjudication::class)->resolve($u->organization_id, $claim['identity'], 'supported', 'Customer confirmed on call.', $u->id);
        $result = app(ClaimExplanation::class)->explain($u->organization_id, $claim['identity']);
        self::assertSame('adjudicated_supported', $result['conclusion']);
        self::assertSame('human_adjudication', $result['basis']);
        self::assertSame('human_adjudication', $result['reasons'][0]['code']);
        self::assertSame('Customer confirmed on call.', $result['reasons'][0]['rationale']);
        self::assertContains('adjudication_overrides_evidence', $result['caveats']);
        self::assertNotContains('evidence_added_since_adjudication', $result['caveats']);
    }

    public function test_evidence_linked_after_adjudication_is_flagged(): void
    {
        $u = $this->user('a');
        $claim = $this->claim($u);
        $this->link($u, $claim['identity'], 7, 'supports');
        $this->link($u, $claim['identity'], 8, 'contradicts');
        app(ContradictionAdjudication::class)->resolve($u->organization_id, $claim['identity'], 'unresolved', 'Waiting on finance.', $u->id);
        Carbon::setTestNow(Carbon::parse('2026-12-08T10:00:00Z'));
        $this->link($u, $claim['identity'], 9, 'supports');
        $result = app(ClaimExplanation::class)->explain($u->organization_id, $claim['identity']);
        self::assertSame('adjudicated_unresolved', $result['conclusion']);
        self::assertContains('evidence_added_since_adjudication', $result['caveats']);
    }

    public function test_revision_supersedes_adjudication_so_evidence_speaks_again(): void
    {
        $u = $this->user('a');
        $claim = $this->claim($u);
        $this->link($u, $claim['identity'], 7, 'supports');
        $this->link($u, $claim['identity'], 8, 'contradicts');
        app(ContradictionAdjudication::class)->resolve($u->organization_id, $claim['identity'], 'supported', 'Reviewed.', $u->id);
        app(ClaimGraph::class)->revise($u->organization_id, $claim['identity'], 'At risk next quarter.', $u->id);
        $result = app(ClaimExplanation::class)->explain($u->organization_id, $claim['identity']);
        self::assertSame('contested_awaiting_review', $result['conclusion']);
        self::assertSame('evidence', $result['basis']);
        self::assertSame(2, $result['version']);
    }

    public function test_retracted_and_stale_claim(): void
    {
        $u = $this->user('a');
        $claim = $this->claim($u);
        $this->link($u, $claim['identity'], 7, 'supports');
        DB::table('evidence_provenance')->where('organization_id', $u->organization_id)
            ->update(['captured_at' => now()->utc()->subDays(45)->format('Y-m-d\TH:i:s\Z')]);
        app(ClaimGraph::class)->retract($u->organization_id, $claim['identity'], $u->id);
        $result = app(ClaimExplanation::class)->explain($u->organization_id, $claim['identity']);
        self::assertSame('retracted', $result['conclusion']);
        self::assertSame('lifecycle', $result['basis']);
        self::assertContains('stale_evidence', $result['caveats']);
    }

    public function test_tenant_isolation(): void
    {
        $a = $this->user('a');
        $b = $this->user('b');
        $claim = $this->claim($a);
        self::assertNull(app(ClaimExplanation::class)->explain($b->organization_id, $claim['identity']));
    }
}
