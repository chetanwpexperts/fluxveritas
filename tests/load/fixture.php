<?php
// Only disposable loopback test databases are permitted.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||config('database.connections.'.config('database.default').'.host')!=='127.0.0.1'||config('database.connections.'.config('database.default').'.database')!=='fluxveritas_load'||!in_array(config('database.default'),['mysql','pgsql'],true)){throw new RuntimeException('Disposable load database required');}
use App\Models\Organization;
use App\Models\WebhookSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
if(($argv[1]??'')==='verify'){
    $expected=['load-race-a'=>10,'load-race-b'=>10,'load-duplicate'=>1];
    foreach($expected as $slug=>$count){
        $actual=DB::table('webhook_events')->join('webhook_sources','webhook_sources.id','=','webhook_events.webhook_source_id')->join('organizations','organizations.id','=','webhook_sources.organization_id')->where('organizations.slug',$slug)->count();
        if($actual!==$count){throw new RuntimeException('Unexpected persisted count for '.$slug.': '.$actual);}
    }
    echo "Persisted counts and tenant isolation verified.\n";exit;
}
if(($argv[1]??'')!=='seed'){throw new RuntimeException('Expected seed or verify');}
$out=[];
foreach(['load-race-a','load-race-b','load-duplicate'] as $slug){
    $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
    $out[$slug]=[];
    for($i=0;$i<2;$i++){
        $s=WebhookSource::create(['organization_id'=>$org->id,'public_id'=>(string)Str::uuid(),'name'=>'Load source '.$i,'secret'=>bin2hex(random_bytes(32)),'mapping'=>['external_id'=>'id','kind'=>'kind','occurred_at'=>'at']]);
        $out[$slug][]=['id'=>$s->public_id,'secret'=>$s->secret];
    }
}
echo json_encode($out,JSON_THROW_ON_ERROR);
