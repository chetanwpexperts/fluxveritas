<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$db=getenv('DB_DATABASE');
if(getenv('APP_ENV')!=='testing'||getenv('DB_CONNECTION')!=='sqlite'||getenv('MAIL_MAILER')!=='array'
    ||!is_string($db)||!is_file($db)||basename($db)!=='qa.sqlite'
    ||!str_starts_with(basename(dirname($db)),'outraq-qa-')||file_exists($root.'/.env')
    ||file_exists($root.'/bootstrap/cache/config.php')){
    throw new RuntimeException('Disposable API fixture only');
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||config('database.default')!=='sqlite'||config('database.connections.sqlite.database')!==$db
    ||\App\Models\WebhookSource::count()!==0||\App\Models\WebhookEvent::count()!==0){
    throw new RuntimeException('Unexpected fixture environment');
}
$data=json_decode(stream_get_contents(STDIN,8192),true,512,JSON_THROW_ON_ERROR);
if(count($data)!==2){throw new RuntimeException('Fixture budget');}
$ids=\Illuminate\Support\Facades\DB::transaction(function()use($data){
    $ids=[];
    foreach($data as $i=>$row){
        if($row['slug']!==['qa-retail','qa-ecommerce'][$i]
            ||!\Illuminate\Support\Str::isUuid($row['public_id'])||!preg_match('/^[a-f0-9]{64}$/D',$row['secret'])){
            throw new RuntimeException('Invalid synthetic source');
        }
        $org=\App\Models\Organization::where('slug',$row['slug'])->sole();
        $source=\App\Models\WebhookSource::create(['organization_id'=>$org->id,'public_id'=>$row['public_id'],
            'name'=>'Synthetic API source','secret'=>$row['secret'],'mapping'=>['external_id'=>'event.id','kind'=>'event.type','occurred_at'=>'event.time']]);
        $ids[]=$source->id;
    }
    return $ids;
});
echo json_encode($ids,JSON_THROW_ON_ERROR);
