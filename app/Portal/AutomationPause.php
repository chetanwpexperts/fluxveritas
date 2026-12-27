<?php
namespace App\Portal;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Workspace-wide emergency stop. While paused, no MCP tool call, workflow action or
 * AI provider request starts. Records keep being created (alerts, pending runs), so
 * nothing is lost; they wait until an owner resumes.
 */
final class AutomationPause
{
    public const LOCKED = 423;

    public function paused(int $organizationId): bool
    {
        // A suspended workspace counts as paused, so no AI, MCP or workflow action starts.
        return DB::table('organizations')->where('id', $organizationId)
            ->where(fn ($q) => $q->whereNotNull('automation_paused_at')->orWhereNotNull('suspended_at'))->exists();
    }

    /** @return array{paused_at:string,by:?string,reason:?string}|null */
    public function state(int $organizationId): ?array
    {
        $row = DB::table('organizations as o')->leftJoin('users as u', function ($join) {
            $join->on('u.id', '=', 'o.automation_paused_by')->whereColumn('u.organization_id', 'o.id');
        })->where('o.id', $organizationId)->whereNotNull('o.automation_paused_at')
            ->first(['o.automation_paused_at', 'o.automation_pause_reason', 'u.name']);
        return $row ? ['paused_at' => (string) $row->automation_paused_at, 'by' => $row->name, 'reason' => $row->automation_pause_reason] : null;
    }

    /** Stops the request with 423 when the workspace is paused. */
    public function assertRunning(int $organizationId): void
    {
        abort_if($this->paused($organizationId), self::LOCKED, 'AI and automation are paused for this workspace. An owner can resume them.');
    }

    public function pause(User $user, string $reason): bool
    {
        $org = $this->owner($user);
        $reason = trim($reason);
        abort_if($reason === '' || mb_strlen($reason) > 200, 422);
        return DB::transaction(function () use ($org, $user, $reason) {
            $row = DB::table('organizations')->where('id', $org)->lockForUpdate()->first();
            if ($row->automation_paused_at !== null) {
                return false;
            }
            DB::table('organizations')->where('id', $org)->update([
                'automation_paused_at' => now(), 'automation_paused_by' => $user->id, 'automation_pause_reason' => $reason,
            ]);
            DB::table('automation_pause_events')->insert(['organization_id' => $org, 'actor_id' => $user->id, 'action' => 'pause', 'reason' => $reason, 'created_at' => now()]);
            return true;
        });
    }

    public function resume(User $user): bool
    {
        $org = $this->owner($user);
        return DB::transaction(function () use ($org, $user) {
            $row = DB::table('organizations')->where('id', $org)->lockForUpdate()->first();
            if ($row->automation_paused_at === null) {
                return false;
            }
            DB::table('organizations')->where('id', $org)->update([
                'automation_paused_at' => null, 'automation_paused_by' => null, 'automation_pause_reason' => null,
            ]);
            DB::table('automation_pause_events')->insert(['organization_id' => $org, 'actor_id' => $user->id, 'action' => 'resume', 'reason' => null, 'created_at' => now()]);
            return true;
        });
    }

    /** Most recent first. */
    public function history(int $organizationId, int $limit = 20)
    {
        return DB::table('automation_pause_events as e')->leftJoin('users as u', function ($join) {
            $join->on('u.id', '=', 'e.actor_id')->whereColumn('u.organization_id', 'e.organization_id');
        })->where('e.organization_id', $organizationId)->orderByDesc('e.id')->limit(max(1, min($limit, 100)))
            ->get(['e.action', 'e.reason', 'e.created_at', 'u.name as actor']);
    }

    private function owner(User $user): int
    {
        abort_unless($user->is_active && $user->role === 'owner' && $user->organization_id, 403);
        return (int) $user->organization_id;
    }
}
