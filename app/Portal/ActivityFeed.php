<?php
namespace App\Portal;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * One plain-language timeline of what AI and automation did in a workspace: tool runs,
 * automation runs, alerts, blocked agent actions, pauses, failed connections and AI
 * summaries. Read-only and tenant-scoped; every source is bounded.
 */
final class ActivityFeed
{
    public const PERIODS = [1, 7, 30];
    private const PER_SOURCE = 60;
    private const LIMIT = 150;

    /** @return array{items:array<int,array{at:CarbonImmutable,tone:string,text:string,route:?string}>,counts:array<string,int>} */
    public function recent(int $org, int $days): array
    {
        abort_unless(in_array($days, self::PERIODS, true), 422);
        $since = CarbonImmutable::now('UTC')->subDays($days);
        $items = array_merge(
            $this->toolRuns($org, $since),
            $this->workflowRuns($org, $since),
            $this->alerts($org, $since),
            $this->pauses($org, $since),
            $this->failedSyncs($org, $since),
            $this->blockedAgents($org, $since),
            $this->aiRuns($org, $since),
        );
        usort($items, fn ($a, $b) => $b['at'] <=> $a['at']);
        $items = array_slice($items, 0, self::LIMIT);
        $counts = ['ran' => 0, 'waiting' => 0, 'blocked' => 0, 'problems' => 0];
        foreach ($items as $item) {
            $counts[$item['group']]++;
        }
        return ['items' => $items, 'counts' => $counts];
    }

    private function item($at, string $group, string $tone, string $text, ?string $route): array
    {
        return ['at' => CarbonImmutable::parse($at, 'UTC'), 'group' => $group, 'tone' => $tone, 'text' => $text, 'route' => $route];
    }

    private function host(?string $endpoint): string
    {
        return ($endpoint ? parse_url($endpoint, PHP_URL_HOST) : null) ?: 'a remote server';
    }

    private function toolRuns(int $org, $since): array
    {
        $rows = DB::table('mcp_runs as r')->join('mcp_connections as c', 'c.id', '=', 'r.mcp_connection_id')
            ->leftJoin('users as u', function ($j) use ($org) { $j->on('u.id', '=', 'r.approved_by')->where('u.organization_id', '=', $org); })
            ->where('c.organization_id', $org)->where('r.updated_at', '>=', $since)->orderByDesc('r.updated_at')->limit(self::PER_SOURCE)
            ->get(['r.tool', 'r.status', 'r.auto_approved', 'r.updated_at', 'c.endpoint', 'u.name as approver']);
        $out = [];
        foreach ($rows as $r) {
            $what = '“'.$r->tool.'” on '.$this->host($r->endpoint);
            [$group, $tone, $text] = match ($r->status) {
                'awaiting_approval' => ['waiting', 'warn', 'Waiting for approval: run '.$what],
                'running' => ['ran', 'info', 'Running '.$what],
                'succeeded' => ['ran', 'ok', $r->auto_approved ? 'Ran '.$what.' automatically (low risk)' : 'Ran '.$what.', approved by '.($r->approver ?? 'a former member')],
                'rejected' => ['blocked', 'info', 'Rejected: '.$what],
                'cancelled' => ['blocked', 'info', 'Cancelled before running: '.$what.' (settings changed, paused, or not permitted)'],
                'tool_error' => ['problems', 'bad', 'The tool '.$what.' returned an error'],
                'outcome_unknown' => ['problems', 'bad', 'Result unknown for '.$what.'. Check the external service before trying again'],
                default => ['ran', 'info', str_replace('_', ' ', (string) $r->status).': '.$what],
            };
            $out[] = $this->item($r->updated_at, $group, $tone, $text, 'mcp.execution');
        }
        return $out;
    }

    private function workflowRuns(int $org, $since): array
    {
        $rows = DB::table('workflow_runs as r')->join('workflows as w', 'w.id', '=', 'r.workflow_id')
            ->join('business_rules as br', 'br.id', '=', 'w.business_rule_id')
            ->where('br.organization_id', $org)->where('r.updated_at', '>=', $since)->orderByDesc('r.updated_at')->limit(self::PER_SOURCE)
            ->get(['r.status', 'r.updated_at', 'w.name']);
        $out = [];
        foreach ($rows as $r) {
            $name = 'automation “'.$r->name.'”';
            [$group, $tone, $text] = match ($r->status) {
                'awaiting_approval' => ['waiting', 'warn', 'Waiting for approval: '.$name],
                'queued' => ['waiting', 'info', 'Queued: '.$name.' will run on the next scheduled check'],
                'succeeded' => ['ran', 'ok', 'Ran '.$name],
                'rejected' => ['blocked', 'info', 'Rejected: '.$name],
                'cancelled' => ['blocked', 'info', 'Cancelled: '.$name],
                'failed' => ['problems', 'bad', 'Failed: '.$name],
                default => ['ran', 'info', ucfirst(str_replace('_', ' ', (string) $r->status)).': '.$name],
            };
            $out[] = $this->item($r->updated_at, $group, $tone, ucfirst($text), 'workflows.index');
        }
        return $out;
    }

    private function alerts(int $org, $since): array
    {
        $rows = DB::table('business_alerts as a')->join('business_rules as br', 'br.id', '=', 'a.business_rule_id')
            ->where('br.organization_id', $org)->where('a.created_at', '>=', $since)->orderByDesc('a.created_at')->limit(self::PER_SOURCE)
            ->get(['a.observed_count', 'a.acknowledged_at', 'a.created_at', 'br.name']);
        $out = [];
        foreach ($rows as $r) {
            $out[] = $this->item($r->created_at, 'problems', $r->acknowledged_at ? 'info' : 'warn',
                'Alert: rule “'.$r->name.'” matched ('.$r->observed_count.' observed)'.($r->acknowledged_at ? ' · acknowledged' : ''), 'rules.index');
        }
        return $out;
    }

    private function pauses(int $org, $since): array
    {
        $rows = DB::table('automation_pause_events as e')
            ->leftJoin('users as u', function ($j) { $j->on('u.id', '=', 'e.actor_id')->whereColumn('u.organization_id', 'e.organization_id'); })
            ->where('e.organization_id', $org)->where('e.created_at', '>=', $since)->orderByDesc('e.id')->limit(self::PER_SOURCE)
            ->get(['e.action', 'e.reason', 'e.created_at', 'u.name']);
        $out = [];
        foreach ($rows as $r) {
            $who = $r->name ?? 'A former member';
            $out[] = $r->action === 'pause'
                ? $this->item($r->created_at, 'blocked', 'bad', $who.' paused all AI and automation: '.$r->reason, 'control.index')
                : $this->item($r->created_at, 'ran', 'ok', $who.' resumed AI and automation', 'control.index');
        }
        return $out;
    }

    private function failedSyncs(int $org, $since): array
    {
        $rows = DB::table('sync_runs as s')->join('tool_connections as c', 'c.id', '=', 's.tool_connection_id')
            ->where('c.organization_id', $org)->where('s.status', 'failed')->where('s.updated_at', '>=', $since)
            ->orderByDesc('s.updated_at')->limit(self::PER_SOURCE)->get(['s.updated_at', 'c.driver']);
        $out = [];
        foreach ($rows as $r) {
            $out[] = $this->item($r->updated_at, 'problems', 'bad', 'A '.$r->driver.' connection failed to import data. Check the connection settings', 'tools.index');
        }
        return $out;
    }

    private function blockedAgents(int $org, $since): array
    {
        $rows = DB::table('agent_action_ledger as l')
            ->leftJoin('agent_identities as a', function ($j) { $j->on('a.identity', '=', 'l.agent_identity')->whereColumn('a.organization_id', 'l.organization_id'); })
            ->where('l.organization_id', $org)->where('l.decision', '!=', 'allowed')->orderByDesc('l.sequence')->limit(self::PER_SOURCE)
            ->get(['l.action', 'l.reason', 'l.recorded_at', 'a.display_name']);
        $out = [];
        foreach ($rows as $r) {
            $at = CarbonImmutable::parse($r->recorded_at, 'UTC');
            if ($at->lessThan($since)) {
                continue;
            }
            $out[] = $this->item($at, 'blocked', 'bad', 'Blocked: '.($r->display_name ?? 'an unknown agent').' tried '.str_replace(['.', '_'], ' ', $r->action)
                .($r->reason ? ' ('.str_replace('_', ' ', $r->reason).')' : ''), 'agents.index');
        }
        return $out;
    }

    private function aiRuns(int $org, $since): array
    {
        $rows = DB::table('ai_runs')->where('organization_id', $org)->where('created_at', '>=', $since)
            ->orderByDesc('created_at')->limit(self::PER_SOURCE)->get(['provider', 'purpose', 'status', 'created_at']);
        $out = [];
        foreach ($rows as $r) {
            $what = $r->purpose === 'summary' ? 'AI summary' : 'AI connection test';
            $out[] = $r->status === 'succeeded'
                ? $this->item($r->created_at, 'ran', 'ok', $what.' completed with '.$r->provider, 'ai.execution')
                : $this->item($r->created_at, 'problems', $r->status === 'pending' ? 'info' : 'bad', $what.' with '.$r->provider.': '.$r->status, 'ai.execution');
        }
        return $out;
    }
}
