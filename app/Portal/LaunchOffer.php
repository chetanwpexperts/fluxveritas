<?php
namespace App\Portal;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Launch offer: the first workspaces (default 100) whose owner verifies their email get
 * the Team plan free for a limited time (default 6 months), then move back to Free.
 * Nothing is deleted when the offer ends; limits only stop new items.
 */
final class LaunchOffer
{
    public static function enabled(): bool
    {
        return (bool) config('portal.launch_offer.enabled', true);
    }

    public static function cap(): int
    {
        return max(0, (int) config('portal.launch_offer.cap', 100));
    }

    public static function months(): int
    {
        return max(1, (int) config('portal.launch_offer.months', 6));
    }

    public static function plan(): string
    {
        return (string) config('portal.launch_offer.plan', 'team');
    }

    public static function placesLeft(): int
    {
        try {
            $granted = (int) DB::table('launch_offer_state')->where('id', 1)->value('granted');
        } catch (\Illuminate\Database\QueryException) {
            // Public pages must not fail if the database is unavailable or not migrated: the offer is just hidden.
            return 0;
        }
        return max(0, self::cap() - $granted);
    }

    /** Grants the offer once per workspace, only to a workspace still on Free, while places remain. */
    public static function grant(int $org, ?string $ownerEmail = null): bool
    {
        if (!self::enabled() || !isset(PlanCatalog::PLANS[self::plan()])) {
            return false;
        }
        $ownerEmail ??= (string) DB::table('users')->where('organization_id', $org)->where('role', 'owner')->orderBy('id')->value('email');
        if ($ownerEmail === '' || EmailPolicy::disposable($ownerEmail)) {
            return false;
        }
        $claim = EmailPolicy::mailboxKey($ownerEmail);
        return DB::transaction(function () use ($org, $claim) {
            $state = DB::table('launch_offer_state')->where('id', 1)->lockForUpdate()->first();
            if (!$state || (int) $state->granted >= self::cap()) {
                return false;
            }
            $row = DB::table('organizations')->where('id', $org)->lockForUpdate()->first(['plan', 'offer_granted_at', 'suspended_at']);
            if (!$row || $row->offer_granted_at !== null || $row->suspended_at !== null || ($row->plan ?? 'free') !== 'free') {
                return false;
            }
            // One offer per mailbox: name+1@gmail.com and n.ame@gmail.com count as name@gmail.com.
            if (DB::table('organizations')->where('offer_claim_hash', $claim)->exists()) {
                return false;
            }
            PlanCatalog::assign($org, self::plan());
            DB::table('organizations')->where('id', $org)->update([
                'offer_granted_at' => now(), 'offer_ends_at' => now()->addMonthsNoOverflow(self::months()), 'offer_claim_hash' => $claim, 'updated_at' => now(),
            ]);
            DB::table('launch_offer_state')->where('id', 1)->update(['granted' => (int) $state->granted + 1]);
            return true;
        });
    }

    /** Moves workspaces whose offer has ended back to Free. Run by the scheduler. */
    public static function expire(): int
    {
        $count = 0;
        $due = DB::table('organizations')->whereNotNull('offer_ends_at')->where('offer_ends_at', '<=', now())
            ->where('plan', self::plan())->orderBy('id')->limit(500)->pluck('id');
        foreach ($due as $id) {
            DB::transaction(function () use ($id, &$count) {
                $row = DB::table('organizations')->where('id', $id)->lockForUpdate()->first(['plan', 'offer_ends_at']);
                if (!$row || $row->offer_ends_at === null || Carbon::parse($row->offer_ends_at)->isFuture() || $row->plan !== self::plan()) {
                    return;
                }
                PlanCatalog::assign((int) $id, 'free');
                DB::table('organizations')->where('id', $id)->update(['offer_ends_at' => null, 'updated_at' => now()]);
                $count++;
            });
        }
        return $count;
    }

    public static function endsAt(int $org): ?Carbon
    {
        $value = DB::table('organizations')->where('id', $org)->value('offer_ends_at');
        return $value ? Carbon::parse($value) : null;
    }
}
