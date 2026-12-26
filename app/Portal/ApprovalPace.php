<?php
namespace App\Portal;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Approval fatigue signal: how many requests this person approved by hand in the last
 * few minutes. Many fast approvals usually mean they are not being read.
 */
final class ApprovalPace
{
    public const WINDOW_MINUTES = 10;
    public const WARN_AT = 10;

    public function recentManualApprovals(User $user): int
    {
        $since = now()->subMinutes(self::WINDOW_MINUTES);
        $mcp = DB::table('mcp_runs')->where('approved_by', $user->id)->where('auto_approved', false)->where('approved_at', '>=', $since)->count();
        $workflows = DB::table('workflow_runs')->where('approved_by', $user->id)->where('approved_at', '>=', $since)->count();
        return $mcp + $workflows;
    }

    /** Null when the pace is fine, otherwise a plain-language warning. */
    public function warning(User $user): ?string
    {
        $count = $this->recentManualApprovals($user);
        if ($count < self::WARN_AT) {
            return null;
        }
        return 'You approved '.$count.' requests in the last '.self::WINDOW_MINUTES.' minutes. Slow down and read each request before approving. If most of them are routine, mark those tools as low risk instead.';
    }
}
