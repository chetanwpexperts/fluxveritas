<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$db=getenv('DB_DATABASE');$home=getenv('HOME');
if(getenv('APP_ENV')!=='testing'||getenv('DB_CONNECTION')!=='sqlite'||getenv('MAIL_MAILER')!=='array'
    ||!is_string($db)||!is_file($db)||basename($db)!=='qa.sqlite'
    ||!str_starts_with(basename(dirname($db)),'outraq-qa-')||$home!==dirname($db)
    ||file_exists($root.'/.env')||file_exists($root.'/bootstrap/cache/config.php')){
    throw new RuntimeException('Disposable mutation fixture only');
}
$data=json_decode(stream_get_contents(STDIN,131072),true,512,JSON_THROW_ON_ERROR);
$file=realpath($data['file']);
if(!$file||!str_starts_with($file,$home.'/mutants-')||basename($file)!=='mutant.php'||count($data['cases'])>300){
    throw new RuntimeException('Invalid mutation fixture');
}
$group=$data['group'];
if(!in_array($group,['app/Modules/Simulation/Domain/GoalProjection.php','app/Modules/Simulation/Application/CompareScenarios.php'],true)){
    throw new RuntimeException('Unexpected mutation group');
}
require $root.'/vendor/autoload.php';
// Load the copied class before autoload can resolve the original. No Laravel boot or DB writes.
require $file;
$result=[];
if($group==='app/Modules/Simulation/Domain/GoalProjection.php'){
    $service=new \App\Modules\Simulation\Domain\GoalProjection();
    foreach($data['cases'] as $p){
        $result[]=$service->project($p['observed'],$p['direction'],$p['target'],$p['delta']);
    }
}else{
    $service=new \App\Modules\Simulation\Application\CompareScenarios(new \App\Modules\Simulation\Domain\GoalProjection());
    foreach($data['cases'] as $p){
        $scenario=['name'=>'Synthetic','low'=>0,'expected'=>0,'high'=>0,'cost_minor'=>$p['cost'],'benefit_minor'=>$p['benefit'],'hours'=>0];
        $result[]=$service->compare(0,'at_least',1,[$scenario])[0]['net_minor'];
    }
}
echo json_encode($result,JSON_THROW_ON_ERROR);
