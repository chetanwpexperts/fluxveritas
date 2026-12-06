<?php
declare(strict_types=1);

namespace App\Modules\Events\Infrastructure;

use App\Modules\Events\Contracts\BusinessEvent;
use App\Modules\Events\Contracts\EventConsumer;
use Illuminate\Support\Facades\DB;

final class EventReceiptConsumer implements EventConsumer
{
    public const NAME = 'receipt.v1';

    public function handle(int $eventId, BusinessEvent $event): void
    {
        DB::table('business_event_receipts')->insertOrIgnore([
            'business_event_id'=>$eventId, 'consumer'=>self::NAME, 'received_at'=>now()->utc(),
        ]);
        if (!DB::table('business_event_receipts')->where('business_event_id',$eventId)
            ->where('consumer',self::NAME)->exists()) {
            throw new \RuntimeException('Receipt persistence failed');
        }
    }
}
