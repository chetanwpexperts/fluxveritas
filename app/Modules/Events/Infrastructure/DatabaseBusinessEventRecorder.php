<?php
declare(strict_types=1);

namespace App\Modules\Events\Infrastructure;

use App\Modules\Events\Contracts\BusinessEvent;
use App\Modules\Events\Contracts\BusinessEventRecorder;
use Illuminate\Support\Facades\DB;

final class DatabaseBusinessEventRecorder implements BusinessEventRecorder
{
    public function record(BusinessEvent $event): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Business events require a source transaction');
        }
        $source = DB::table('business_alerts as a')
            ->join('business_rules as r','r.id','=','a.business_rule_id')
            ->where('a.id',$event->subjectId)
            ->where('r.organization_id',$event->organizationId)
            ->exists();
        if (!$source) {
            throw new \InvalidArgumentException('Event source does not belong to organization');
        }
        $identity = ['organization_id'=>$event->organizationId,'event_type'=>$event->type,
            'subject_id'=>$event->subjectId,'schema_version'=>BusinessEvent::VERSION];
        $time = $event->occurredAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        DB::table('business_events')->insertOrIgnore($identity+['occurred_at'=>$time]);
        $stored = DB::table('business_events')->where($identity)->first();
        if (!$stored || (string) $stored->occurred_at !== $time) {
            throw new \LogicException('Conflicting business event or failed persistence');
        }
    }
}
