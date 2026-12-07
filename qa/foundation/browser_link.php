<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$db=getenv('DB_DATABASE');
if(getenv('APP_ENV')!=='testing'||getenv('DB_CONNECTION')!=='sqlite'||getenv('MAIL_MAILER')!=='array'
    ||!is_string($db)||!is_file($db)||basename($db)!=='qa.sqlite'
    ||!str_starts_with(basename(dirname($db)),'outraq-qa-')||file_exists($root.'/.env')
    ||file_exists($root.'/bootstrap/cache/config.php')){
    throw new RuntimeException('Disposable browser fixture only');
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||config('database.default')!=='sqlite'||config('database.connections.sqlite.database')!==$db){
    throw new RuntimeException('Unexpected fixture environment');
}
$data=json_decode(stream_get_contents(STDIN,4096),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/^browser-[a-f0-9]{12}@example\.test$/D',$data['email'])){
    throw new RuntimeException('Synthetic identity required');
}
$user=\App\Models\User::where('email',$data['email'])->sole();
if($user->hasVerifiedEmail()){throw new RuntimeException('Expected unverified user');}
echo json_encode(['url'=>\Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify',now()->addMinutes(10),
    ['id'=>$user->id,'hash'=>sha1($user->getEmailForVerification())])],JSON_THROW_ON_ERROR);
