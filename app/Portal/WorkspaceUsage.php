<?php
namespace App\Portal;

use App\Models\MemberInvitation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Resource counts and limits for one workspace. Counts only, never record contents. */
final class WorkspaceUsage
{
    /** @return array{0:array<string,array{0:string,1:int}>,1:array<string,int>} */
    public static function for(int $org): array
    {
        $organization = Organization::findOrFail($org);
        $connections = DB::table('tool_connections')->where('organization_id', $org);
        $usage = [
            'connections' => ['Polling connections', (clone $connections)->count()],
            'webhook_sources' => ['Webhook sources', DB::table('webhook_sources')->where('organization_id', $org)->count()],
            'mcp_connections' => ['MCP connections', DB::table('mcp_connections')->where('organization_id', $org)->count()],
            'events' => ['Stored events', ResourceLimits::events($org)],
            'daily_syncs' => ['Retained sync runs today (UTC)', DB::table('sync_runs')->whereIn('tool_connection_id', (clone $connections)->select('id'))->where('created_at', '>=', now()->utc()->startOfDay())->count()],
            'members' => ['Members and reserved invitations', User::where('organization_id', $org)->count() + MemberInvitation::where('organization_id', $org)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count()],
        ];
        $limits = [];
        foreach ($usage as $key => $row) {
            $limits[$key] = $key === 'members' ? min((int) $organization->max_employees, PlanCatalog::cap('members', $org)) : ResourceLimits::limit($key, $org);
        }
        return [$usage, $limits];
    }
}
