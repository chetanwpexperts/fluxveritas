<?php
declare(strict_types=1);
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use App\Modules\Events\Contracts\BusinessEvent;
use App\Modules\Events\Contracts\EventConsumer;
use App\Modules\Events\Infrastructure\EventDeliveryProcessor;
use App\Modules\Events\Infrastructure\EventReceiptConsumer;

$root=dirname(__DIR__,2);
$db=getenv('DB_DATABASE');
if(getenv('APP_ENV')!=='testing'||getenv('DB_CONNECTION')!=='sqlite'||getenv('MAIL_MAILER')!=='array'
    ||!is_string($db)||!is_file($db)||basename($db)!=='qa.sqlite'
    ||!str_starts_with(basename(dirname($db)),'outraq-qa-')||file_exists($root.'/.env')
    ||file_exists($root.'/bootstrap/cache/config.php')){
    throw new RuntimeException('Disposable model fixture only');
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||config('database.default')!=='sqlite'||config('database.connections.sqlite.database')!==$db){
    throw new RuntimeException('Unexpected fixture environment');
}
$data=json_decode(stream_get_contents(STDIN,131072),true,512,JSON_THROW_ON_ERROR);
if(count($data['projection'])>300||count($data['delivery'])>16){throw new RuntimeException('Model budget');}
$result=['projection'=>[],'delivery'=>[]];
$projection=app(\App\Modules\Simulation\Domain\GoalProjection::class);
foreach($data['projection'] as $p){
    $result['projection'][]=$projection->project($p['observed'],$p['direction'],$p['target'],$p['delta']);
}
$org=\App\Models\Organization::where('slug','qa-retail')->sole();
$clock=Carbon::parse('2026-12-07T12:00:00Z');
DB::beginTransaction();
try{
    foreach($data['delivery'] as $i=>$trace){
        if(count($trace['outcomes'])!==3||count($trace['times'])>12){throw new RuntimeException('Trace budget');}
        Carbon::setTestNow($clock);
        $event=DB::table('business_events')->insertGetId(['organization_id'=>$org->id,'event_type'=>BusinessEvent::RULE_ALERT_CREATED,
            'subject_id'=>900000+$i,'schema_version'=>1,'occurred_at'=>$clock]);
        $delivery=DB::table('business_event_deliveries')->insertGetId(['business_event_id'=>$event,
            'consumer'=>EventReceiptConsumer::NAME,'status'=>'pending','available_at'=>$clock]);
        $consumer=new class($trace['outcomes']) implements EventConsumer {
            private int $calls=0;
            public function __construct(private array $outcomes){}
            public function handle(int $eventId,BusinessEvent $event): void {
                (new EventReceiptConsumer())->handle($eventId,$event);
                if(!($this->outcomes[$this->calls++]??false)){throw new RuntimeException('Synthetic failure');}
            }
        };
        $processor=new EventDeliveryProcessor($consumer);
        $steps=[];
        foreach($trace['times'] as $seconds){
            Carbon::setTestNow($clock->copy()->addSeconds($seconds));
            $outcome=$processor->deliver($delivery);
            $row=DB::table('business_event_deliveries')->where('id',$delivery)->first();
            $steps[]=['outcome'=>$outcome,'status'=>$row->status,'attempts'=>(int)$row->attempts,
                'receipts'=>DB::table('business_event_receipts')->where('business_event_id',$event)->count()];
        }
        $result['delivery'][]=$steps;
    }
}finally{
    DB::rollBack();
    Carbon::setTestNow();
}
echo json_encode($result,JSON_THROW_ON_ERROR);
