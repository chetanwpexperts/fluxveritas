<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Governance\Contracts\AccessAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AccessAuditTest extends TestCase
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

    public function test_record_and_recent_round_trip(): void
    {
        $u = $this->user('a');
        $audit = app(AccessAudit::class);
        $entry = $audit->record($u->organization_id, $u->id, 'members.manage', 'allowed', 'project', '5', 'owner grant');
        self::assertSame('members.manage', $entry['permission']);
        self::assertSame('allowed', $entry['decision']);
        self::assertTrue($entry['integrity_verified']);

        $recent = $audit->recent($u->organization_id, 10);
        self::assertCount(1, $recent);
        self::assertSame($entry['id'], $recent[0]['id']);
    }

    public function test_every_call_is_logged_even_when_identical(): void
    {
        $u = $this->user('a');
        $audit = app(AccessAudit::class);
        $audit->record($u->organization_id, $u->id, 'analytics.read', 'allowed');
        $audit->record($u->organization_id, $u->id, 'analytics.read', 'allowed');
        self::assertCount(2, $audit->recent($u->organization_id, 10));
    }

    public function test_recent_orders_newest_first_and_respects_limit(): void
    {
        $u = $this->user('a');
        $audit = app(AccessAudit::class);
        $first = $audit->record($u->organization_id, $u->id, 'analytics.read', 'allowed');
        $second = $audit->record($u->organization_id, $u->id, 'analytics.read', 'allowed');
        $third = $audit->record($u->organization_id, $u->id, 'analytics.read', 'denied');
        $recent = $audit->recent($u->organization_id, 2);
        self::assertCount(2, $recent);
        self::assertSame($third['id'], $recent[0]['id']);
        self::assertSame($second['id'], $recent[1]['id']);
        self::assertNotContains($first['id'], array_column($recent, 'id'));
    }

    public function test_filters_by_actor_and_permission(): void
    {
        $u = $this->user('a');
        $other = $this->user('a-other');
        DB::table('users')->where('id', $other->id)->update(['organization_id' => $u->organization_id]);
        $audit = app(AccessAudit::class);
        $audit->record($u->organization_id, $u->id, 'members.manage', 'allowed');
        $audit->record($u->organization_id, $other->id, 'members.manage', 'denied');
        $audit->record($u->organization_id, $u->id, 'analytics.read', 'allowed');

        $byActor = $audit->recent($u->organization_id, 10, actorId: $u->id);
        self::assertCount(2, $byActor);
        self::assertTrue(collect($byActor)->every(fn ($e) => $e['actor_id'] === $u->id));

        $byPermission = $audit->recent($u->organization_id, 10, permission: 'members.manage');
        self::assertCount(2, $byPermission);
        self::assertTrue(collect($byPermission)->every(fn ($e) => $e['permission'] === 'members.manage'));
    }

    public function test_rejects_invalid_permission_decision_and_reason(): void
    {
        $u = $this->user('a');
        $audit = app(AccessAudit::class);
        try {
            $audit->record($u->organization_id, $u->id, 'Not Valid', 'allowed');
            self::fail('Expected rejection of invalid permission');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        try {
            $audit->record($u->organization_id, $u->id, 'analytics.read', 'maybe');
            self::fail('Expected rejection of invalid decision');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        try {
            $audit->record($u->organization_id, $u->id, 'analytics.read', 'allowed', reason: str_repeat('a', 1001));
            self::fail('Expected rejection of an overlong reason');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_tampered_row_fails_integrity_check_without_affecting_other_rows(): void
    {
        $u = $this->user('a');
        $audit = app(AccessAudit::class);
        $entry = $audit->record($u->organization_id, $u->id, 'members.manage', 'allowed');
        $audit->record($u->organization_id, $u->id, 'analytics.read', 'allowed');
        DB::table('access_audit_entries')->where('id', $entry['id'])->update(['decision' => 'denied']);
        $recent = collect($audit->recent($u->organization_id, 10))->keyBy('id');
        self::assertFalse($recent[$entry['id']]['integrity_verified']);
        self::assertTrue($recent->filter(fn ($e) => $e['id'] !== $entry['id'])->first()['integrity_verified']);
    }

    public function test_tenant_isolation(): void
    {
        $a = $this->user('a');
        $b = $this->user('b');
        $audit = app(AccessAudit::class);
        $audit->record($a->organization_id, $a->id, 'members.manage', 'allowed');
        self::assertSame([], $audit->recent($b->organization_id, 10));
    }
}
