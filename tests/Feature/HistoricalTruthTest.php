<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Claims\Contracts\ClaimGraph;
use App\Modules\Evidence\Contracts\EvidenceProvenance;
use App\Modules\Temporal\Contracts\HistoricalTruth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class HistoricalTruthTest extends TestCase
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
        self::assertNull(app(HistoricalTruth::class)->asOf($u->organization_id, $bogus, new \DateTimeImmutable('2026-06-01')));
    }

    public function test_as_of_before_claim_existed(): void
    {
        $u = $this->user('a');
        $claim = app(ClaimGraph::class)->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
        DB::table('claims')->where('organization_id', $u->organization_id)->update(['created_at' => '2026-06-15 00:00:00']);
        $result = app(HistoricalTruth::class)->asOf($u->organization_id, $claim['identity'], new \DateTimeImmutable('2026-01-01T00:00:00Z'));
        self::assertFalse($result['existed']);
        self::assertArrayNotHasKey('evidence_state', $result);
    }

    public function test_reconstructs_statement_in_effect_before_a_later_revision(): void
    {
        $u = $this->user('a');
        $claims = app(ClaimGraph::class);
        $claim = $claims->open($u->organization_id, 'project', 5, 'delivery_risk', 'Original statement.', $u->id);
        DB::table('claims')->where('organization_id', $u->organization_id)->update(['created_at' => '2026-01-01 00:00:00']);
        $claims->revise($u->organization_id, $claim['identity'], 'Revised statement.', $u->id);
        DB::table('claim_revisions')->where('organization_id', $u->organization_id)->update(['changed_at' => '2026-06-01 00:00:00']);

        $before = app(HistoricalTruth::class)->asOf($u->organization_id, $claim['identity'], new \DateTimeImmutable('2026-03-01T00:00:00Z'));
        self::assertTrue($before['existed']);
        self::assertSame(1, $before['version_in_effect']);
        self::assertSame('Original statement.', $before['statement']);

        $after = app(HistoricalTruth::class)->asOf($u->organization_id, $claim['identity'], new \DateTimeImmutable('2026-09-01T00:00:00Z'));
        self::assertSame(2, $after['version_in_effect']);
        self::assertSame('Revised statement.', $after['statement']);
    }

    public function test_evidence_state_only_counts_links_that_existed_by_as_of(): void
    {
        $u = $this->user('a');
        $claims = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $claims->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
        DB::table('claims')->where('organization_id', $u->organization_id)->update(['created_at' => '2026-01-01 00:00:00']);

        $early = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 7));
        $claims->linkEvidence($u->organization_id, $claim['identity'], $early['identity'], 'supports', $u->id);
        DB::table('claim_evidence_links')->where('evidence_identity', $early['identity'])->update(['created_at' => '2026-02-01 00:00:00']);
        DB::table('evidence_provenance')->where('identity', $early['identity'])->update(['captured_at' => '2026-02-01T00:00:00Z']);

        $late = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 8));
        $claims->linkEvidence($u->organization_id, $claim['identity'], $late['identity'], 'contradicts', $u->id);
        DB::table('claim_evidence_links')->where('evidence_identity', $late['identity'])->update(['created_at' => '2026-05-01 00:00:00']);
        DB::table('evidence_provenance')->where('identity', $late['identity'])->update(['captured_at' => '2026-05-01T00:00:00Z']);

        $mid = app(HistoricalTruth::class)->asOf($u->organization_id, $claim['identity'], new \DateTimeImmutable('2026-03-01T00:00:00Z'));
        self::assertSame('supported', $mid['evidence_state']);
        self::assertSame(['supports' => 1, 'contradicts' => 0, 'insufficient' => 0], $mid['evidence_counts']);
        self::assertSame('current', $mid['freshness']);

        $laterSnapshot = app(HistoricalTruth::class)->asOf($u->organization_id, $claim['identity'], new \DateTimeImmutable('2026-06-01T00:00:00Z'));
        self::assertSame('contested', $laterSnapshot['evidence_state']);
        self::assertSame(['supports' => 1, 'contradicts' => 1, 'insufficient' => 0], $laterSnapshot['evidence_counts']);
    }

    public function test_freshness_is_relative_to_as_of_not_now(): void
    {
        $u = $this->user('a');
        $claims = app(ClaimGraph::class);
        $evidenceService = app(EvidenceProvenance::class);
        $claim = $claims->open($u->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $u->id);
        DB::table('claims')->where('organization_id', $u->organization_id)->update(['created_at' => '2026-01-01 00:00:00']);
        $evidence = $evidenceService->captureBusinessEvent($u->organization_id, $this->event($u->organization_id, 7));
        $claims->linkEvidence($u->organization_id, $claim['identity'], $evidence['identity'], 'supports', $u->id);
        DB::table('claim_evidence_links')->where('evidence_identity', $evidence['identity'])->update(['created_at' => '2026-01-10 00:00:00']);
        DB::table('evidence_provenance')->where('identity', $evidence['identity'])->update(['captured_at' => '2026-01-10T00:00:00Z']);

        // Only 5 days old as of 2026-01-15, even though it would be "stale" relative to today.
        $result = app(HistoricalTruth::class)->asOf($u->organization_id, $claim['identity'], new \DateTimeImmutable('2026-01-15T00:00:00Z'));
        self::assertSame('current', $result['freshness']);
    }

    public function test_tenant_isolation(): void
    {
        $a = $this->user('a');
        $b = $this->user('b');
        $claim = app(ClaimGraph::class)->open($a->organization_id, 'project', 5, 'delivery_risk', 'At risk.', $a->id);
        self::assertNull(app(HistoricalTruth::class)->asOf($b->organization_id, $claim['identity'], new \DateTimeImmutable('2026-06-01')));
    }
}
