<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Governance\Contracts\AccessAudit;
use App\Modules\Governance\Contracts\PermissionGuard;
use App\Portal\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionGuardTest extends TestCase
{
    use RefreshDatabase;

    private function org(string $slug): Organization
    {
        return Organization::create(['name' => $slug, 'slug' => $slug]);
    }

    #[DataProvider('roleGrantProvider')]
    public function test_decision_matches_permissions_allows_exactly(string $role, string $permission, bool $expected): void
    {
        $org = $this->org('a');
        $guard = app(PermissionGuard::class);
        self::assertSame($expected, $guard->check($org->id, null, $role, true, $permission));
    }

    public static function roleGrantProvider(): array
    {
        return [
            'owner can manage members' => ['owner', 'members.manage', true],
            'owner can manage secrets' => ['owner', 'secrets.manage', true],
            'admin can manage members' => ['admin', 'members.manage', true],
            'admin cannot manage secrets' => ['admin', 'secrets.manage', false],
            'manager can read analytics' => ['manager', 'analytics.read', true],
            'manager cannot manage members' => ['manager', 'members.manage', false],
            'viewer can read analytics' => ['viewer', 'analytics.read', true],
            'employee has no grants' => ['employee', 'analytics.read', false],
            'unknown role has no grants' => ['nonexistent_role', 'analytics.read', false],
        ];
    }

    public function test_inactive_user_is_always_denied_regardless_of_role(): void
    {
        $org = $this->org('a');
        $guard = app(PermissionGuard::class);
        self::assertFalse($guard->check($org->id, null, 'owner', false, 'members.manage'));
    }

    public function test_decision_is_identical_to_calling_permissions_allows_directly(): void
    {
        $org = $this->org('a');
        $u = new User(['name' => 'u', 'email' => 'u@example.com', 'password' => 'secure-password-123']);
        $u->organization_id = $org->id;
        $u->role = 'manager';
        $u->is_active = true;
        $u->save();
        $direct = Permissions::allows($u, 'external.execute');
        $viaGuard = app(PermissionGuard::class)->check($org->id, $u->id, 'manager', true, 'external.execute');
        self::assertSame($direct, $viaGuard);
    }

    public function test_every_decision_is_recorded_in_the_access_audit(): void
    {
        $org = $this->org('a');
        $u = new User(['name' => 'u', 'email' => 'u@example.com', 'password' => 'secure-password-123']);
        $u->organization_id = $org->id;
        $u->role = 'manager';
        $u->is_active = true;
        $u->save();
        $guard = app(PermissionGuard::class);
        $guard->check($org->id, $u->id, 'manager', true, 'analytics.read', 'project', '9');
        $guard->check($org->id, $u->id, 'manager', true, 'secrets.manage');

        $recent = app(AccessAudit::class)->recent($org->id, 10);
        self::assertCount(2, $recent);
        $byPermission = collect($recent)->keyBy('permission');
        self::assertSame('allowed', $byPermission['analytics.read']['decision']);
        self::assertSame('project', $byPermission['analytics.read']['resource_type']);
        self::assertSame('denied', $byPermission['secrets.manage']['decision']);
        self::assertTrue($byPermission['analytics.read']['integrity_verified']);
        self::assertSame($u->id, $byPermission['secrets.manage']['actor_id']);
    }

    public function test_invalid_permission_format_is_rejected_by_the_underlying_audit(): void
    {
        $org = $this->org('a');
        $guard = app(PermissionGuard::class);
        $this->expectException(\InvalidArgumentException::class);
        $guard->check($org->id, null, 'owner', true, 'Not A Valid Permission');
    }
}
