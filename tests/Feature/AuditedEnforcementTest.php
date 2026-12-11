<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Governance\Contracts\AccessAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AuditedEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private function member(Organization $org, string $email, string $role): User
    {
        $u = new User(['name' => $role, 'email' => $email, 'password' => 'secure-password-123']);
        $u->organization_id = $org->id;
        $u->role = $role;
        $u->is_active = true;
        $u->save();
        return $u;
    }

    public function test_members_page_records_allowed_and_denied_decisions(): void
    {
        $org = Organization::create(['name' => 'a', 'slug' => 'a']);
        $owner = $this->member($org, 'owner@example.com', 'owner');
        $viewer = $this->member($org, 'viewer@example.com', 'viewer');

        $this->actingAs($owner)->get('/members')->assertOk();
        $this->actingAs($viewer)->get('/members')->assertForbidden();

        $entries = collect(app(AccessAudit::class)->recent($org->id, 10, permission: 'members.manage'));
        self::assertCount(2, $entries);
        self::assertSame('allowed', $entries->firstWhere('actor_id', $owner->id)['decision']);
        self::assertSame('denied', $entries->firstWhere('actor_id', $viewer->id)['decision']);
        self::assertTrue($entries->every(fn ($e) => $e['integrity_verified']));
    }

    public function test_intelligence_page_records_allowed_and_denied_decisions(): void
    {
        $org = Organization::create(['name' => 'a', 'slug' => 'a']);
        $viewer = $this->member($org, 'viewer@example.com', 'viewer');
        $employee = $this->member($org, 'employee@example.com', 'employee');

        $this->actingAs($viewer)->get('/intelligence')->assertOk();
        $this->actingAs($employee)->get('/intelligence')->assertForbidden();

        $entries = collect(app(AccessAudit::class)->recent($org->id, 10, permission: 'analytics.read'));
        self::assertCount(2, $entries);
        self::assertSame('allowed', $entries->firstWhere('actor_id', $viewer->id)['decision']);
        self::assertSame('denied', $entries->firstWhere('actor_id', $employee->id)['decision']);
    }

    public function test_display_only_checks_do_not_write_audit_rows(): void
    {
        $org = Organization::create(['name' => 'a', 'slug' => 'a']);
        $owner = $this->member($org, 'owner@example.com', 'owner');

        // The dashboard and nav call Permissions::allows() only to decide what to show.
        $this->actingAs($owner)->get('/dashboard')->assertOk();
        self::assertSame(0, DB::table('access_audit_entries')->count());
    }

    public function test_decisions_stay_within_the_actors_organization(): void
    {
        $a = Organization::create(['name' => 'a', 'slug' => 'a']);
        $b = Organization::create(['name' => 'b', 'slug' => 'b']);
        $ownerA = $this->member($a, 'owner-a@example.com', 'owner');

        $this->actingAs($ownerA)->get('/members')->assertOk();
        self::assertCount(1, app(AccessAudit::class)->recent($a->id, 10));
        self::assertSame([], app(AccessAudit::class)->recent($b->id, 10));
    }
}
