<?php
declare(strict_types=1);

$root=dirname(__DIR__,2);
$db=getenv('DB_DATABASE');
if(getenv('APP_ENV')!=='testing'||getenv('DB_CONNECTION')!=='sqlite'||getenv('MAIL_MAILER')!=='array'
    ||!is_string($db)||!is_file($db)||basename($db)!=='qa.sqlite'
    ||!str_starts_with(basename(dirname($db)),'outraq-qa-')||file_exists($root.'/.env')
    ||file_exists($root.'/bootstrap/cache/config.php')){
    throw new RuntimeException('Disposable business fixture only');
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||config('database.default')!=='sqlite'||config('database.connections.sqlite.database')!==$db){
    throw new RuntimeException('Unexpected fixture environment');
}
$data=json_decode(stream_get_contents(STDIN,131072),true,512,JSON_THROW_ON_ERROR);
if(count($data['money'])>200||count($data['goals'])>300){throw new RuntimeException('Fixture budget');}
$comparison=app(\App\Modules\Simulation\Contracts\ScenarioComparison::class);
$goals=app(\App\Portal\BusinessGoals::class);
$captured=\Illuminate\Support\Carbon::parse('2026-12-07T12:00:00Z');
$result=['money'=>[],'goals'=>[]];
foreach($data['money'] as $i=>$p){
    $scenario=['name'=>'Synthetic','low'=>-1,'expected'=>0,'high'=>1,'cost_minor'=>$p['cost'],
        'benefit_minor'=>$p['benefit'],'hours'=>0];
    $rows=$comparison->compare(null,'at_least',1,[$scenario]);
    if(count($rows)!==1){throw new RuntimeException('Unexpected scenario count');}
    $row=$rows[0];$unknown=true;
    foreach(['low','expected','high'] as $key){
        $case=$row['cases'][$key];
        $unknown=$unknown&&array_key_exists('projected',$case)&&$case['projected']===null
            &&array_key_exists('gap',$case)&&$case['gap']===null;
    }
    $result['money'][]=['cost_minor'=>$row['cost_minor'],'benefit_minor'=>$row['benefit_minor'],
        'net_minor'=>$row['net_minor'],'unknown_baseline_preserved'=>$unknown];
}
foreach($data['goals'] as $p){
    $goal=new \App\Models\BusinessGoal(['direction'=>$p['direction'],'target'=>$p['target'],'due_date'=>$p['due']]);
    $result['goals'][]=$goals->assess($goal,['observed_value'=>$p['observed'],'coverage'=>$p['coverage'],'captured_at'=>$captured]);
}
echo json_encode($result,JSON_THROW_ON_ERROR);
