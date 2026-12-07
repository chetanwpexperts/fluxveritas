<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);$db=getenv('DB_DATABASE');
if(getenv('APP_ENV')!=='testing'||getenv('DB_CONNECTION')!=='sqlite'||getenv('MAIL_MAILER')!=='array'
    ||!is_string($db)||!is_file($db)||basename($db)!=='qa.sqlite'
    ||!str_starts_with(basename(dirname($db)),'outraq-qa-')||file_exists($root.'/.env')
    ||file_exists($root.'/bootstrap/cache/config.php')){throw new RuntimeException('Disposable security fixture only');}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||config('database.default')!=='sqlite'||config('database.connections.sqlite.database')!==$db){
    throw new RuntimeException('Unexpected fixture environment');
}
$result=\Illuminate\Support\Facades\DB::transaction(function(){
    $out=[];
    foreach(['owner','viewer','admin'] as $role){
        $u=\App\Models\User::where('email','qa-retail-'.$role.'@example.test')->sole();
        $password=bin2hex(random_bytes(24));
        $u->forceFill(['password'=>$password,'email_verified_at'=>now()])->save();
        $out[$role]=['id'=>$u->id,'email'=>$u->email,'password'=>$password];
    }
    $a=\App\Models\User::findOrFail($out['owner']['id']);
    $b=\App\Models\User::where('email','qa-ecommerce-owner@example.test')->sole();
    $out['foreign_member']=\App\Models\User::where('email','qa-ecommerce-viewer@example.test')->sole()->id;
    foreach([['own_goal',$a,'SECURITY-QA-OWN'],['foreign_goal',$b,'SECURITY-QA-FOREIGN']] as [$key,$user,$title]){
        $g=\App\Models\BusinessGoal::create(['organization_id'=>$user->organization_id,'created_by'=>$user->id,
            'title'=>$title,'metric'=>'observed_events','direction'=>'at_least','target'=>1,'due_date'=>now()->addDay()->toDateString(),'status'=>'active']);
        $out[$key]=$g->id;
    }
    return $out;
});
echo json_encode($result,JSON_THROW_ON_ERROR);
