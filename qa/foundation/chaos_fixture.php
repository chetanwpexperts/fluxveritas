<?php
declare(strict_types=1);
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use App\Modules\Events\Contracts\BusinessEvent;
use App\Modules\Events\Contracts\EventConsumer;
use App\Modules\Events\Infrastructure\EventDeliveryProcessor;
use App\Modules\Events\Infrastructure\EventReceiptConsumer;

$root=dirname(__DIR__,2);$db=getenv('DB_DATABASE');
if(getenv('APP_ENV')!=='testing'||getenv('DB_CONNECTION')!=='sqlite'||getenv('MAIL_MAILER')!=='array'
    ||!is_string($db)||!is_file($db)||basename($db)!=='qa.sqlite'
    ||!str_starts_with(basename(dirname($db)),'outraq-qa-')||file_exists($root.'/.env')
    ||file_exists($root.'/bootstrap/cache/config.php')){throw new RuntimeException('Disposable recovery fixture only');}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||config('database.default')!=='sqlite'||config('database.connections.sqlite.database')!==$db){
    throw new RuntimeException('Unexpected fixture environment');
}
$data=json_decode(stream_get_contents(STDIN,4096),true,512,JSON_THROW_ON_ERROR);
$mode=$data['mode'];
$org=\App\Models\Organization::where('slug','qa-retail')->sole();
$clock=Carbon::parse('2026-12-07T12:00:00Z');
if($mode==='seed'){
    $ids=DB::transaction(function()use($org,$clock){
        $out=[];
        foreach(['crash'=>910001,'retry'=>910002,'terminal'=>910003,'version'=>910004] as $name=>$subject){
            $event=DB::table('business_events')->insertGetId(['organization_id'=>$org->id,
                'event_type'=>BusinessEvent::RULE_ALERT_CREATED,'subject_id'=>$subject,
                'schema_version'=>$name==='version'?999:1,'occurred_at'=>$clock]);
            $id=DB::table('business_event_deliveries')->insertGetId(['business_event_id'=>$event,
                'consumer'=>EventReceiptConsumer::NAME,'status'=>'pending','available_at'=>$clock]);
            $out[$name]=['event'=>$event,'delivery'=>$id];
        }
        return $out;
    });
    echo json_encode($ids,JSON_THROW_ON_ERROR);exit;
}
if(!in_array($mode,['crash','fail','success'],true)||!in_array($data['seconds'],[0,29,30,89,90,300],true)){
    throw new RuntimeException('Invalid recovery action');
}
$id=(int)$data['delivery'];
$row=DB::table('business_event_deliveries as d')->join('business_events as e','e.id','=','d.business_event_id')
    ->where('d.id',$id)->where('e.organization_id',$org->id)->whereBetween('e.subject_id',[910001,910004])->first();
if(!$row){throw new RuntimeException('Synthetic event required');}
Carbon::setTestNow($clock->copy()->addSeconds($data['seconds']));
$consumer=new class($mode) implements EventConsumer{
    public function __construct(private string $mode){}
    public function handle(int $eventId,BusinessEvent $event): void{
        (new EventReceiptConsumer())->handle($eventId,$event);
        if($this->mode==='crash'){
            // Marker proves the database write was reached. Parent kills only this child process.
            fwrite(STDOUT,"RECEIPT_WRITTEN\n");fflush(STDOUT);
            sleep(30);
            throw new RuntimeException('Crash handshake timed out');
        }
        if($this->mode==='fail'){throw new RuntimeException('Synthetic consumer failure');}
    }
};
$outcome=(new EventDeliveryProcessor($consumer))->deliver($id);
echo json_encode(['outcome'=>$outcome],JSON_THROW_ON_ERROR);
