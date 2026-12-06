<?php
declare(strict_types=1);

namespace App\Modules\Events\Infrastructure;

use App\Modules\Events\Contracts\BusinessEvent;
use App\Modules\Events\Contracts\EventConsumer;
use Illuminate\Support\Facades\DB;

/** Bounded local delivery; row locks and a savepoint make effects and completion atomic. */
final class EventDeliveryProcessor
{
    public const MAX_ATTEMPTS = 3;
    public const MAX_BATCH = 100;

    public function __construct(private readonly EventConsumer $consumer) {}

    public function tick(int $limit = 50): array
    {
        if ($limit < 1 || $limit > self::MAX_BATCH) {
            throw new \InvalidArgumentException('Invalid delivery batch size');
        }
        $name = EventReceiptConsumer::NAME;
        // Discover by absence, not a high-water event ID: concurrent commits may arrive out of order.
        $candidates = DB::table('business_events as e')->select('e.id')->selectRaw('ROW_NUMBER() OVER (PARTITION BY e.organization_id ORDER BY e.id) AS tenant_rank')->whereNotExists(function ($q) use ($name) {
            $q->selectRaw('1')->from('business_event_deliveries as d')
                ->whereColumn('d.business_event_id','e.id')->where('d.consumer',$name);
        });
        $ids = DB::query()->fromSub($candidates,'ranked')->orderBy('tenant_rank')->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id,$name) {
                if (!DB::table('business_events')->where('id',$id)->lockForUpdate()->first()) {
                    return;
                }
                if (!DB::table('business_event_deliveries')->where('business_event_id',$id)->where('consumer',$name)->exists()) {
                    DB::table('business_event_deliveries')->insert([
                        'business_event_id'=>$id,'consumer'=>$name,'status'=>'pending','available_at'=>now()->utc(),
                    ]);
                }
            });
        }
        $ready = DB::table('business_event_deliveries as d')->join('business_events as e','e.id','=','d.business_event_id')
            ->where('d.consumer',$name)->where('d.status','pending')->where('d.available_at','<=',now()->utc())
            ->select('d.id','d.available_at')->selectRaw('ROW_NUMBER() OVER (PARTITION BY e.organization_id ORDER BY d.available_at, d.id) AS tenant_rank');
        $due = DB::query()->fromSub($ready,'ranked')->orderBy('tenant_rank')->orderBy('available_at')->orderBy('id')->limit($limit)->pluck('id');
        $result = ['completed'=>0,'retry'=>0,'failed'=>0,'skipped'=>0];
        foreach ($due as $id) {
            $result[$this->deliver((int)$id)]++;
        }
        return $result;
    }

    public function deliver(int $id): string
    {
        return DB::transaction(function () use ($id) {
            $row = DB::table('business_event_deliveries')->where('id',$id)
                ->where('consumer',EventReceiptConsumer::NAME)->lockForUpdate()->first();
            if (!$row || $row->status !== 'pending' || new \DateTimeImmutable($row->available_at,new \DateTimeZone('UTC')) > now()->utc()) {
                return 'skipped';
            }
            $attempt = (int)$row->attempts + 1;
            try {
                DB::transaction(function () use ($row) {
                    $source = DB::table('business_events')->where('id',$row->business_event_id)->first();
                    if (!$source || (int)$source->schema_version !== BusinessEvent::VERSION) {
                        throw new \UnexpectedValueException('Unknown event version');
                    }
                    $event = new BusinessEvent((int)$source->organization_id,$source->event_type,
                        (int)$source->subject_id,new \DateTimeImmutable($source->occurred_at,new \DateTimeZone('UTC')));
                    $this->consumer->handle((int)$source->id,$event);
                });
            } catch (\Exception $exception) {
                // Inner transaction rolls back consumer writes. Store only a fixed error code.
                $terminal = $attempt >= self::MAX_ATTEMPTS;
                DB::table('business_event_deliveries')->where('id',$id)->update([
                    'attempts'=>$attempt,'status'=>$terminal?'failed':'pending',
                    'available_at'=>now()->utc()->addSeconds(30 * (2 ** ($attempt-1))),
                    'error_code'=>'consumer_failed',
                ]);
                return $terminal?'failed':'retry';
            }
            DB::table('business_event_deliveries')->where('id',$id)->update([
                'attempts'=>$attempt,'status'=>'completed','completed_at'=>now()->utc(),'error_code'=>null,
            ]);
            return 'completed';
        });
    }
}
