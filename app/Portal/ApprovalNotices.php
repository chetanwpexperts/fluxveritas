<?php
namespace App\Portal;

use App\Mail\ApprovalDigest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Tells workspace owners by email when something waits for their approval.
 * Summaries never contain tool arguments, results or credentials.
 */
final class ApprovalNotices
{
    public const MIN_MINUTES_BETWEEN_EMAILS = 5;
    public const MAX_ATTEMPTS = 5;
    public const MAX_ITEMS_PER_EMAIL = 10;

    public function record(int $organizationId, string $kind, int $subjectId, string $summary, ?string $risk = null): void
    {
        DB::table('approval_notices')->insertOrIgnore([
            'organization_id' => $organizationId, 'kind' => $kind, 'subject_id' => $subjectId,
            'summary' => mb_substr($summary, 0, 300), 'risk' => $risk, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function enabled(int $organizationId): bool
    {
        $settings = json_decode((string) DB::table('organizations')->where('id', $organizationId)->value('settings'), true) ?: [];
        return ($settings['approval_emails'] ?? true) !== false;
    }

    public function setEnabled(int $organizationId, bool $enabled): void
    {
        DB::transaction(function () use ($organizationId, $enabled) {
            $row = DB::table('organizations')->where('id', $organizationId)->lockForUpdate()->first(['settings']);
            $settings = json_decode((string) $row->settings, true) ?: [];
            $settings['approval_emails'] = $enabled;
            DB::table('organizations')->where('id', $organizationId)->update(['settings' => json_encode($settings, JSON_THROW_ON_ERROR)]);
        });
    }

    /** Sends at most one summary per workspace per run. Returns the number of emails sent. */
    public function dispatchDue(): int
    {
        $sent = 0;
        $orgs = DB::table('approval_notices')->whereNull('sent_at')->where('attempts', '<', self::MAX_ATTEMPTS)
            ->distinct()->limit(200)->pluck('organization_id');
        foreach ($orgs as $org) {
            $org = (int) $org;
            if (!$this->enabled($org) || DB::table('organizations')->where('id', $org)->whereNotNull('suspended_at')->exists()) {
                // Emails off, or the workspace is suspended: settle the items so they are not sent later in a burst.
                DB::table('approval_notices')->where('organization_id', $org)->whereNull('sent_at')->update(['sent_at' => now(), 'updated_at' => now()]);
                continue;
            }
            $recent = DB::table('approval_notices')->where('organization_id', $org)
                ->where('sent_at', '>=', now()->subMinutes(self::MIN_MINUTES_BETWEEN_EMAILS))->exists();
            if ($recent) {
                continue;
            }
            $items = DB::table('approval_notices')->where('organization_id', $org)->whereNull('sent_at')
                ->where('attempts', '<', self::MAX_ATTEMPTS)->orderBy('id')->get(['id', 'kind', 'summary', 'risk']);
            $owners = DB::table('users')->where('organization_id', $org)->where('role', 'owner')->where('is_active', true)
                ->whereNotNull('email_verified_at')->pluck('email')->all();
            $ids = $items->pluck('id')->all();
            if ($owners === []) {
                DB::table('approval_notices')->whereIn('id', $ids)->update(['sent_at' => now(), 'updated_at' => now()]);
                continue;
            }
            $workspace = (string) DB::table('organizations')->where('id', $org)->value('name');
            try {
                Mail::to($owners)->send(new ApprovalDigest($workspace, $items->take(self::MAX_ITEMS_PER_EMAIL)->all(), $items->count()));
                DB::table('approval_notices')->whereIn('id', $ids)->update(['sent_at' => now(), 'updated_at' => now()]);
                $sent++;
            } catch (\Throwable $e) {
                DB::table('approval_notices')->whereIn('id', $ids)->increment('attempts');
                Log::warning('Approval email failed.', ['organization_id' => $org, 'error' => class_basename($e)]);
            }
        }
        return $sent;
    }
}
