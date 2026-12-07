<?php
declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\IntegrationEvent;
use App\Models\SyncRun;
use App\Modules\Goals\Infrastructure\AuthorizedGoalReader;
use App\Modules\Identity\Contracts\ActorContext;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$root=dirname(__DIR__,2);
$db=getenv('DB_DATABASE');
// Reject before Laravel boot: no arbitrary database or existing environment.
if(getenv('APP_ENV')!=='testing'||getenv('DB_CONNECTION')!=='sqlite'
    ||!is_string($db)||!is_file($db)||basename($db)!=='qa.sqlite'
    ||!str_starts_with(basename(dirname($db)),'outraq-qa-')
    ||getenv('MAIL_MAILER')!=='array'||file_exists($root.'/.env')
    ||file_exists($root.'/bootstrap/cache/config.php')){
    throw new RuntimeException('Disposable lab only');
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||config('database.default')!=='sqlite'
    ||config('database.connections.sqlite.database')!==$db||Organization::count()!==0){
    throw new RuntimeException('Expected empty disposable database');
}
$plan=json_decode(stream_get_contents(STDIN,65536),true,512,JSON_THROW_ON_ERROR);
$now=new DateTimeImmutable($plan['as_of']);
if(count($plan['profiles'])>10){throw new RuntimeException('Fixture budget');}
$actors=[];$result=[];
DB::transaction(function()use($plan,$now,&$actors,&$result){
    foreach($plan['profiles'] as $p){
        if(!preg_match('/^qa-[a-z]+$/D',$p['slug'])||count($p['offsets'])>100||count($p['roles'])!==6){
            throw new RuntimeException('Invalid fixture profile');
        }
        $org=Organization::create(['name'=>'Synthetic '.$p['slug'],'slug'=>$p['slug']]);
        foreach($p['roles'] as $role){
            $u=new User(['name'=>'Synthetic '.$role['role'],'email'=>$p['slug'].'-'.$role['role'].'@example.test',
                'password'=>bin2hex(random_bytes(24))]);
            $u->organization_id=$org->id;$u->role=$role['role'];$u->is_active=$role['active'];
            $u->email_verified_at=$role['verified']?$now:null;$u->save();
            $actors[$p['slug']][$role['role']]=new ActorContext((int)$org->id,(int)$u->id);
        }
        if($p['state']==='empty'){continue;}
        $c=ToolConnection::create(['organization_id'=>$org->id,'driver'=>'github','resource'=>'synthetic/'.$p['slug'],
            'credential'=>'synthetic-invalid-credential','last_synced_at'=>$now]);
        foreach($p['offsets'] as $i=>$days){
            IntegrationEvent::create(['tool_connection_id'=>$c->id,'external_id'=>'qa-'.$i,'kind'=>'commit',
                'occurred_at'=>$now->modify('-'.(int)$days.' days'),'metadata'=>[]]);
        }
        SyncRun::create(['tool_connection_id'=>$c->id,'status'=>'failed','finished_at'=>$now->modify('-2 days')]);
        SyncRun::create(['tool_connection_id'=>$c->id,'status'=>$p['state']==='failed'?'failed':'succeeded','finished_at'=>$now]);
        if($p['state']==='partial'){
            ToolConnection::create(['organization_id'=>$org->id,'driver'=>'github','resource'=>'synthetic/unobserved',
                'credential'=>'synthetic-invalid-credential']);
        }
    }
});
$reader=app(AuthorizedGoalReader::class);
function outcome(callable $call): int {
    try{$call();return 200;}catch(HttpExceptionInterface $e){return $e->getStatusCode();}
}
foreach($actors as $slug=>$roles){
    $owner=$roles['owner'];
    foreach(['observed_events','failed_syncs'] as $metric){
        $m=$reader->measure($owner,$metric,$now);
        $result[$slug][$metric]=['observed_value'=>$m->observedValue,'coverage'=>$m->coverage];
    }
    foreach($roles as $role=>$actor){
        $result[$slug]['roles'][$role]=outcome(fn()=> $reader->measure($actor,'observed_events',$now));
    }
    // Select a different tenant without trusting any input actor role.
    foreach($actors as $otherSlug=>$otherRoles){
        if($otherSlug!==$slug){
            $foreign=new ActorContext($owner->organizationId,$otherRoles['owner']->actorId);
            $result[$slug]['foreign_actor']=outcome(fn()=> $reader->measure($foreign,'observed_events',$now));
            break;
        }
    }
}
echo json_encode($result,JSON_THROW_ON_ERROR);
