<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Adjudication\Contracts\ContradictionAdjudication;
use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use App\Modules\Explanation\Contracts\ClaimExplanation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ClaimExplanationTest extends TestCase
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
        self::assertNull(app(ClaimExplanation::class)->explain($u->organization_id, $bogus));
    }

    public function test_explains_a_claim_with_no_evidence(): void
    {
        $u = $this->user('a');
        $claim = app(ClaimGraph::class)->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
        $result = app(ClaimExplanation::class)->explain($u->organization_id, $claim['identity']);
        self::assertSame('insufficient', $result['conclusion']);
        self::assertSame('insufficient', $result['confidence_summary']['coverage']);
        self::assertSame('unknown', $result['confidence_summary']['freshness']);
        self::assertSame('unknown', $result['confidence_summary']['verification_state']);
        self::assertSame([], $result['evidence']);
        self::assertNull($result['adjudication']);
    }

    public function test_explains_a_contested_claim_and_includes_adjudication_once_resolved(): void
    {
        $u = $this->user('a');
        $claims = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $claims->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
        $support = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 7));
        $against = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 8));
        $claims->linkEvidence($u->organization_id, $claim['identity'], $support['identity'], 'supports', $u->id);
        $claims->linkEvidence($u->organization_id, $claim['identity'], $against['identity'], 'contradicts', $u->id);

        $before = app(ClaimExplanation::class)->explain($u->organization_id, $claim['identity']);
        self::assertSame('contested', $before['conclusion']);
        self::assertCount(2, $before['evidence']);
        self::assertNull($before['adjudication']);
        self::assertStringContainsString('has not yet been resolved by a human reviewer', $before['narrative']);

        app(ContradictionAdjudication::class)->resolve($u->organization_id, $claim['identity'], 'supported', 'Contradicting source was retracted.', $u->id);
        $after = app(ClaimExplanation::class)->explain($u->organization_id, $claim['identity']);
        self::assertSame('supported', $after['adjudication']['resolution']);
        self::assertStringContainsString('A human reviewer resolved this as "supported"', $after['narrative']);
    }

    public function test_tenant_isolation(): void
    {
        $a = $this->user('a');
        $b = $this->user('b');
        $claim = app(ClaimGraph::class)->open($a->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $a->id);
        self::assertNull(app(ClaimExplanation::class)->explain($b->organization_id, $claim['identity']));
    }
}
