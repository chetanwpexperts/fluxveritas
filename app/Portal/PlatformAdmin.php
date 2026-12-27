<?php
namespace App\Portal;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Platform operator actions across workspaces. Every action is recorded in
 * platform_admin_actions. An admin can never act on their own workspace or account,
 * so they cannot lock themselves out or hide their own changes.
 */
final class PlatformAdmin
{
    public function changePlan(User $admin, int $org, string $plan, ?string $ip): bool
    {
        $this->guardWorkspace($admin, $org);
        abort_unless(isset(PlanCatalog::PLANS[$plan]), 422);
        $before = PlanCatalog::plan($org);
        if ($before === $plan) {
            return false;
        }
        DB::transaction(function () use ($admin, $org, $plan, $before, $ip) {
            PlanCatalog::assign($org, $plan);
            // A plan set by the admin replaces any launch offer, so it does not revert later.
            DB::table('organizations')->where('id', $org)->update(['offer_ends_at' => null]);
            $this->record($admin, 'plan_changed', $org, null, $before.' → '.$plan, $ip);
        });
        return true;
    }

    public function suspend(User $admin, int $org, string $reason, ?string $ip): bool
    {
        $this->guardWorkspace($admin, $org);
        $reason = $this->reason($reason);
        return DB::transaction(function () use ($admin, $org, $reason, $ip) {
            $row = DB::table('organizations')->where('id', $org)->lockForUpdate()->first(['suspended_at']);
            if ($row->suspended_at !== null) {
                return false;
            }
            DB::table('organizations')->where('id', $org)->update(['suspended_at' => now(), 'suspended_reason' => $reason, 'updated_at' => now()]);
            $this->record($admin, 'workspace_suspended', $org, null, $reason, $ip);
            return true;
        });
    }

    public function reactivate(User $admin, int $org, ?string $ip): bool
    {
        $this->guardWorkspace($admin, $org);
        return DB::transaction(function () use ($admin, $org, $ip) {
            $row = DB::table('organizations')->where('id', $org)->lockForUpdate()->first(['suspended_at']);
            if ($row->suspended_at === null) {
                return false;
            }
            DB::table('organizations')->where('id', $org)->update(['suspended_at' => null, 'suspended_reason' => null, 'updated_at' => now()]);
            $this->record($admin, 'workspace_reactivated', $org, null, null, $ip);
            return true;
        });
    }

    public function setUserActive(User $admin, int $org, int $userId, bool $active, string $reason, ?string $ip): bool
    {
        $this->guardWorkspace($admin, $org);
        $reason = $this->reason($reason);
        return DB::transaction(function () use ($admin, $org, $userId, $active, $reason, $ip) {
            $user = DB::table('users')->where('id', $userId)->where('organization_id', $org)->lockForUpdate()->first(['id', 'is_active']);
            abort_unless($user, 404);
            if ((bool) $user->is_active === $active) {
                return false;
            }
            DB::table('users')->where('id', $userId)->update(['is_active' => $active, 'updated_at' => now()]);
            $this->record($admin, $active ? 'user_reactivated' : 'user_suspended', $org, $userId, $reason, $ip);
            return true;
        });
    }

    /** Grant or revoke from the server console only. */
    public function setAdmin(User $user, bool $admin): bool
    {
        if ((bool) $user->is_platform_admin === $admin) {
            return false;
        }
        DB::transaction(function () use ($user, $admin) {
            DB::table('users')->where('id', $user->id)->update(['is_platform_admin' => $admin, 'updated_at' => now()]);
            DB::table('platform_admin_actions')->insert([
                'admin_id' => null, 'action' => $admin ? 'admin_granted' : 'admin_revoked',
                'organization_id' => $user->organization_id, 'target_user_id' => $user->id,
                'detail' => 'Server console', 'ip' => null, 'created_at' => now(),
            ]);
        });
        return true;
    }

    private function guardWorkspace(User $admin, int $org): void
    {
        abort_unless($admin->is_platform_admin && $admin->is_active, 404);
        abort_unless(DB::table('organizations')->where('id', $org)->exists(), 404);
        abort_if((int) $admin->organization_id === $org, 422, 'You cannot change your own workspace from the platform admin.');
    }

    private function reason(string $reason): string
    {
        $reason = trim(preg_replace('/\s+/u', ' ', $reason) ?? '');
        abort_if($reason === '' || mb_strlen($reason) > 200, 422, 'Give a reason of up to 200 characters.');
        return $reason;
    }

    private function record(User $admin, string $action, int $org, ?int $target, ?string $detail, ?string $ip): void
    {
        DB::table('platform_admin_actions')->insert([
            'admin_id' => $admin->id, 'action' => $action, 'organization_id' => $org, 'target_user_id' => $target,
            'detail' => $detail === null ? null : mb_substr($detail, 0, 300), 'ip' => $ip === null ? null : substr($ip, 0, 45),
            'created_at' => now(),
        ]);
    }
}
