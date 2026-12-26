<?php
namespace App\Portal;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Owner onboarding checklist computed from real workspace records, never from clicks. */
final class GettingStarted
{
    /** @return array<int,array{label:string,hint:string,done:bool,route:string}>|null null when hidden */
    public function steps(User $user): ?array
    {
        if ($user->role !== 'owner') {
            return null;
        }
        $org = (int) $user->organization_id;
        $settings = json_decode((string) DB::table('organizations')->where('id', $org)->value('settings'), true) ?: [];
        if (!empty($settings['getting_started_dismissed'])) {
            return null;
        }
        $connected = DB::table('tool_connections')->where('organization_id', $org)->exists()
            || DB::table('webhook_sources')->where('organization_id', $org)->exists()
            || DB::table('mcp_connections')->where('organization_id', $org)->exists();
        $rules = DB::table('business_rules')->where('organization_id', $org)->exists();
        $workflows = DB::table('workflows as w')->join('business_rules as r', 'r.id', '=', 'w.business_rule_id')->where('r.organization_id', $org)->exists();
        return [
            ['label' => 'Verify your email', 'hint' => 'Keeps your account recoverable and secure.', 'done' => $user->hasVerifiedEmail(), 'route' => 'account.security'],
            ['label' => 'Connect a tool', 'hint' => 'GitHub, GitLab, a REST API, a webhook or an MCP server. Nothing shows until data flows in.', 'done' => $connected, 'route' => 'marketplace.index'],
            ['label' => 'Create an alert rule', 'hint' => 'Get told when activity drops, spikes or a connection fails.', 'done' => $rules, 'route' => 'rules.index'],
            ['label' => 'Add an automation with approval', 'hint' => 'Decide what runs automatically and what waits for you.', 'done' => $workflows, 'route' => 'workflows.index'],
            ['label' => 'Set a business goal', 'hint' => 'Measure whether the work is actually helping.', 'done' => DB::table('business_goals')->where('organization_id', $org)->exists(), 'route' => 'goals.index'],
            ['label' => 'Invite a teammate', 'hint' => 'Give each person only the access they need.', 'done' => DB::table('users')->where('organization_id', $org)->count() > 1 || DB::table('member_invitations')->where('organization_id', $org)->exists(), 'route' => 'members.index'],
        ];
    }

    public function dismiss(User $user): void
    {
        abort_unless($user->is_active && $user->role === 'owner', 403);
        DB::transaction(function () use ($user) {
            $row = DB::table('organizations')->where('id', $user->organization_id)->lockForUpdate()->first(['settings']);
            $settings = json_decode((string) $row->settings, true) ?: [];
            $settings['getting_started_dismissed'] = true;
            DB::table('organizations')->where('id', $user->organization_id)->update(['settings' => json_encode($settings, JSON_THROW_ON_ERROR)]);
        });
    }
}
