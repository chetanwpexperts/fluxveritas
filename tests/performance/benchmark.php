<?php
// CLI only, isolated CI database; no production connection or external HTTP.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Organization,User,BusinessGoal,BusinessGoalObservation,ToolConnection,IntegrationEvent,WebhookSource,WebhookEvent};
use App\Portal\{EntityMapping,ConflictDetector,BusinessMemory,EvidenceEngine,DecisionEngine,BusinessRisk,ExecutiveCenter,OutcomeLearning,CommandCenter,ImpactSimulator};
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

function requireCheck(bool $ok,string $message): void { if(!$ok){throw new RuntimeException($message);} }
$driver=config('database.default');$cfg=config('database.connections.'.$driver);
requireCheck(PHP_SAPI==='cli'&&app()->environment('testing')&&getenv('GITHUB_ACTIONS')==='true','CI testing environment required');
requireCheck(in_array($driver,['mysql','pgsql'],true)&&$cfg['host']==='127.0.0.1'&&$cfg['database']==='fluxveritas_benchmark'&&empty($cfg['url']),'Dedicated loopback benchmark database required');
requireCheck(!DB::table('organizations')->exists()&&!DB::table('users')->exists(),'Empty migrated database required');
Http::preventStrayRequests();
$today=now()->utc()->startOfDay();
$owners=[];$entities=[];$goals=[];$projects=[];$viewer=null;
$seedOnly=($argv[1]??'')==='http-fixture';
$password=$seedOnly?getenv('LOAD_TEST_PASSWORD'):null;
if($seedOnly){requireCheck(is_string($password)&&strlen($password)>=16,'Ephemeral load password required');}
DB::transaction(function()use(&$owners,&$entities,&$goals,&$projects,&$viewer,$today,$password){
    $mapping=app(EntityMapping::class);$detector=app(ConflictDetector::class);$memory=app(BusinessMemory::class);
    for($o=0;$o<3;$o++){
        $org=Organization::create(['name'=>'Benchmark tenant '.$o,'slug'=>'benchmark-'.$o]);
        for($u=0;$u<($o===0?8:6);$u++){
            $user=new User(['name'=>"Synthetic user $o-$u",'email'=>"benchmark-$o-$u@example.test",'password'=>($password??Str::random(32))]);
            $user->organization_id=$org->id;$user->role=$u===0?'owner':'viewer';$user->is_active=true;$user->save();
            if($u===0){$owners[$o]=$user;}elseif($o===0&&$u===1){$viewer=$user;}
        }
        $owner=$owners[$o];
        for($j=0;$j<($o===0?4:3);$j++){
            $id=DB::table('projects')->insertGetId(['organization_id'=>$org->id,'name'=>"Tenant $o project $j",'status'=>'active']);
            $projects[$o][]=$id;
            for($k=0;$k<20;$k++){DB::table('tasks')->insert(['project_id'=>$id,'assigned_to'=>$owner->id,'assigned_by'=>$owner->id,'title'=>"Tenant $o task $j-$k",'status'=>$k<10?'pending':'completed','due_date'=>$today->copy()->subDay()->toDateString()]);}
        }
        $c=ToolConnection::create(['organization_id'=>$org->id,'driver'=>'github','resource'=>"synthetic/tenant-$o",'credential'=>'synthetic-not-a-real-token']);
        $s=WebhookSource::create(['organization_id'=>$org->id,'name'=>"Tenant $o source",'public_id'=>(string)Str::uuid(),'secret'=>Str::random(64),'mapping'=>['external_id'=>'id','kind'=>'kind','occurred_at'=>'at']]);
        // 5000 polling + 5000 webhook events total, including 15 comparable pairs.
        $n=$o===0?2000:1500;
        for($start=0;$start<$n;$start+=100){
            $poll=[];$web=[];
            for($k=$start;$k<min($start+100,$n);$k++){
                $at=$today->copy()->subDays(1+$k%14)->addHour();
                $poll[]=['tool_connection_id'=>$c->id,'external_id'=>"evt-$k",'kind'=>'created','occurred_at'=>$at,'metadata'=>'{}','created_at'=>$today,'updated_at'=>$today];
                $web[]=['webhook_source_id'=>$s->id,'external_id'=>"evt-$k",'kind'=>$k<5?'completed':'created','occurred_at'=>$at,'created_at'=>$today,'updated_at'=>$today];
            }
            DB::table('integration_events')->insert($poll);DB::table('webhook_events')->insert($web);
        }
        for($j=0;$j<($o===0?10:5);$j++){
            $entity=$mapping->create($owner,['name'=>"Tenant $o entity $j",'type'=>'process']);$entities[$o][]=$entity;
            if($j>=5){continue;}
            $e=IntegrationEvent::where('tool_connection_id',$c->id)->where('external_id',"evt-$j")->firstOrFail();
            $w=WebhookEvent::where('webhook_source_id',$s->id)->where('external_id',"evt-$j")->firstOrFail();
            foreach([['connection',$c->id],['webhook_source',$s->id],['poll_event',$e->id],['webhook_event',$w->id]] as [$type,$id]){
                $mapping->link($owner,$entity,['record_type'=>$type,'record_id'=>$id,'relationship'=>'related_to']);
            }
            $detector->addComparison($owner,$entity,['left_type'=>'connection','left_id'=>$c->id,'right_type'=>'webhook_source','right_id'=>$s->id]);
        }
        for($j=0;$j<5;$j++){
            $g=BusinessGoal::create(['organization_id'=>$org->id,'created_by'=>$owner->id,'title'=>"Tenant $o goal $j",'metric'=>'overdue_tasks','direction'=>'at_most','target'=>5,'due_date'=>$today->copy()->subDay()->toDateString(),'status'=>'active']);
            $goals[$o][]=$g->id;
            $rows=[];
            for($d=1;$d<=60;$d++){$rows[]=['business_goal_id'=>$g->id,'recorded_by'=>$owner->id,'observed_value'=>2,'assessment'=>'target_met','coverage'=>'observed_records','captured_at'=>$today->copy()->subDays($d)->addHour()];}
            DB::table('business_goal_observations')->insert($rows);
        }
        for($j=0;$j<($o===0?20:15);$j++){
            $d=$memory->create($owner,['title'=>"Tenant $o decision $j",'rationale'=>'Synthetic benchmark','intended_outcome'=>'Reduce backlog','review_due_date'=>$today->toDateString(),'finding_key'=>'overdue_tasks']);
            if($j<10){$memory->review($owner,$d->id,['outcome'=>$j<6?'achieved':'partial','notes'=>'Synthetic outcome']);}
        }
    }
});
$expected=['organizations'=>3,'users'=>20,'projects'=>10,'tasks'=>200,'integration_events'=>5000,'webhook_events'=>5000,'business_goals'=>15,'business_goal_observations'=>900,'business_decisions'=>50,'business_decision_reviews'=>30,'business_entities'=>20,'entity_source_comparisons'=>15];
foreach($expected as $table=>$count){requireCheck(DB::table($table)->count()===$count,'Fixture count mismatch: '.$table);}
if($seedOnly){
    // Additional owners exercise independent per-user limits without bypassing login.
    // Each tenant keeps its existing data; only disposable test accounts are added.
    $accounts=[];
    for($i=0;$i<50;$i++){
        $o=$i%3;$u=new User(['name'=>'Load user '.$i,'email'=>'load-'.$i.'@example.test','password'=>$password]);
        $u->organization_id=$owners[$o]->organization_id;$u->role='owner';$u->is_active=true;$u->email_verified_at=now();$u->save();
        $accounts[]=['email'=>$u->email,'tenant'=>$o,'foreign_entity'=>$entities[($o+1)%3][0]];
    }
    echo json_encode(['accounts'=>$accounts,'fixture'=>$expected,'viewer'=>'benchmark-0-1@example.test'],JSON_THROW_ON_ERROR)."\n";
    exit;
}
$queryCount=0;$sqlMs=0.0;$counting=false;
DB::listen(function($event)use(&$queryCount,&$sqlMs,&$counting){if($counting){$queryCount++;$sqlMs+=$event->time;}});
$rows=[];$failures=[];
function measure(string $name,callable $work,callable $verify,int $budget): void {
    global $queryCount,$sqlMs,$counting,$rows,$failures;
    $verify($work()); // warm-up not counted
    $samples=[];
    for($i=0;$i<10;$i++){
        gc_collect_cycles();memory_reset_peak_usage();$base=memory_get_usage();$queryCount=0;$sqlMs=0.0;$counting=true;$start=hrtime(true);
        try{$result=$work();}finally{$elapsed=(hrtime(true)-$start)/1e6;$counting=false;}
        $peak=max(0,memory_get_peak_usage()-$base);
        $samples[]=['ms'=>round($elapsed,3),'queries'=>$queryCount,'sql_ms'=>round($sqlMs,3),'peak_delta_bytes'=>$peak];
        $verify($result);unset($result);
    }
    $times=array_column($samples,'ms');sort($times);
    $mean=array_sum($times)/count($times);$p95=$times[(int)ceil(count($times)*.95)-1];
    $maxQueries=max(array_column($samples,'queries'));$peak=max(array_column($samples,'peak_delta_bytes'));
    $row=['operation'=>$name,'samples'=>count($times),'mean_ms'=>round($mean,3),'p95_ms'=>$p95,'max_queries'=>$maxQueries,'query_budget'=>$budget,'max_sql_ms'=>max(array_column($samples,'sql_ms')),'peak_delta_bytes'=>$peak,'serial_ops_per_sec'=>round(1000/max(.001,$mean),2)];
    $row['pass']=$maxQueries<=$budget&&$p95<=2000&&$peak<=64*1024*1024;
    $rows[]=$row;if(!$row['pass']){$failures[]=$name.' exceeded a regression budget';}
    echo json_encode($row,JSON_THROW_ON_ERROR)."\n";
}
$a=$owners[0];
$evidence=app(EvidenceEngine::class);$decisions=app(DecisionEngine::class);$risk=app(BusinessRisk::class);$executive=app(ExecutiveCenter::class);$learning=app(OutcomeLearning::class);$conflicts=app(ConflictDetector::class);$command=app(CommandCenter::class);$sim=app(ImpactSimulator::class);
measure('command center',fn()=>$command->snapshot($a),fn($x)=>requireCheck($x['active_projects']===4&&$x['overdue_tasks']===40,'Command center counts'),30);
measure('evidence',fn()=>$evidence->scan($a),fn($x)=>requireCheck(collect($x['findings'])->firstWhere('key','overdue_tasks')['count']===40,'Evidence count'),20);
measure('decision engine',fn()=>$decisions->analyze($a),function($x){
    requireCheck($x['goal_count']===5&&$x['entities_scanned']===10&&$x['entity_count']===10,'Decision scope');
    requireCheck(count(array_filter($x['items'],fn($i)=>str_ends_with($i['key'],':conflict')))===5,'Decision conflict count');
},120);
measure('risk',fn()=>$risk->analyze($a),fn($x)=>requireCheck($x['anomalies']===5&&$x['signals'][0]['samples']===60,'Risk count and history'),135);
measure('executive',fn()=>$executive->snapshot($a),fn($x)=>requireCheck($x['goal_statuses']['past_due']===5&&$x['open_decisions']===10&&$x['reviews_due']===10&&$x['outcomes']['achieved']===6&&$x['modeled_goals']===5,'Executive counts'),165);
measure('outcome learning',fn()=>$learning->summarize($a),fn($x)=>requireCheck($x['reviewed']===10&&(float)$x['groups']['overdue_tasks']['achieved_share']===60.0,'Outcome share'),5);
measure('conflict scan',fn()=>$conflicts->scan($a,$entities[0][0]),fn($x)=>requireCheck(count($x['findings'])===1&&$x['findings'][0]['key']==='event_kind_mismatch','Conflict classification'),12);
$scenario=[['name'=>'Reduce backlog','low'=>20,'expected'=>35,'high'=>40,'cost_minor'=>10000,'benefit_minor'=>25000,'hours'=>5]];
measure('impact simulation',fn()=>$sim->compare($a,$goals[0][0],$scenario),fn($x)=>requireCheck($x['results'][0]['cases']['expected']['projected']===5&&$x['results'][0]['cases']['expected']['gap']===0,'Simulation arithmetic'),6);
for($o=0;$o<3;$o++){
    $x=$executive->snapshot($owners[$o]);requireCheck($x['operations']['overdue_tasks']===($o===0?40:30)&&$x['goal_statuses']['past_due']===5&&$x['open_decisions']===($o===0?10:5),'Tenant count isolation');
    for($j=0;$j<5;$j++){requireCheck(count($conflicts->scan($owners[$o],$entities[$o][$j])['findings'])===1,'Expected conflict per entity');}
}
foreach([[$owners[1],$entities[0][0],404],[$viewer,$entities[0][0],403]] as [$u,$id,$status]){
    try{$conflicts->scan($u,$id);throw new RuntimeException('Unauthorized entity access');}catch(HttpExceptionInterface $e){requireCheck($e->getStatusCode()===$status,'Unexpected access status');}
}
foreach($expected as $table=>$count){requireCheck(DB::table($table)->count()===$count,'Read benchmark mutated fixture: '.$table);}
Http::assertNothingSent();
$report=['database'=>$driver,'fixture'=>$expected,'metrics'=>$rows,'failures'=>$failures,'scope'=>'In-process sequential engine calls; not HTTP concurrency or production capacity'];
file_put_contents(__DIR__.'/report.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
$summary="## Large dataset benchmark ($driver)\n\n| Engine | Mean ms | p95 ms | Max queries / budget | Peak delta MiB | Serial ops/s | Result |\n|---|---:|---:|---:|---:|---:|---|\n";
foreach($rows as $row){$summary.=sprintf("| %s | %.2f | %.2f | %d / %d | %.2f | %.2f | %s |\n",$row['operation'],$row['mean_ms'],$row['p95_ms'],$row['max_queries'],$row['query_budget'],$row['peak_delta_bytes']/1048576,$row['serial_ops_per_sec'],$row['pass']?'PASS':'FAIL');}
if($path=getenv('GITHUB_STEP_SUMMARY')){file_put_contents($path,$summary,FILE_APPEND);}
requireCheck(!$failures,implode('; ',$failures));
echo "All fixture, numeric, isolation and regression checks passed.\n";
