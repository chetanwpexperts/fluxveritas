<?php
declare(strict_types=1);

namespace App\Modules\Events\Infrastructure;

use Illuminate\Support\Facades\DB;

/** Explicit operator-only retention. Never delete pending or failed deliveries. */
final class EventRetention
{
    public function prune(int $organizationId, bool $apply = false): int
    {
        if ($organizationId < 1) {
            throw new \InvalidArgumentException('Invalid organization');
        }
        $days = max(30,min(365,(int)config('business_events.retention_days',90)));
        $cutoff = now()->utc()->subDays($days);
        return DB::transaction(function () use ($organizationId,$apply,$cutoff) {
            $ids=DB::table('business_events as e')
                ->where('e.organization_id',$organizationId)->where('e.occurred_at','<',$cutoff)
                ->whereExists(function ($q) use ($cutoff) {
                    $q->selectRaw('1')->from('business_event_deliveries as d')
                        ->whereColumn('d.business_event_id','e.id')->where('d.consumer',EventReceiptConsumer::NAME)
                        ->where('d.status','completed')->where('d.completed_at','<',$cutoff);
                })->whereNotExists(function ($q) use ($cutoff) {
                    $q->selectRaw('1')->from('business_event_deliveries as d')
                        ->whereColumn('d.business_event_id','e.id')
                        ->where(function ($q) use ($cutoff) {
                            $q->where('d.status','!=','completed')->orWhereNull('d.completed_at')->orWhere('d.completed_at','>=',$cutoff);
                        });
                })->whereExists(function ($q) {
                    $q->selectRaw('1')->from('business_event_receipts as r')->whereColumn('r.business_event_id','e.id')
                        ->where('r.consumer',EventReceiptConsumer::NAME);
                })->orderBy('e.id')->limit(500)->lockForUpdate()->pluck('e.id');
            if (!$apply) {
                return $ids->count();
            }
            return DB::table('business_events')->where('organization_id',$organizationId)->whereIn('id',$ids)->delete();
        });
    }
}
