<?php
// Standalone disposable SQLite fixture. Never run against a workspace database.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Organization,User,BusinessGoal,BusinessGoalObservation,ToolConnection,IntegrationEvent,WebhookSource,WebhookEvent};
use App\Portal\{EntityMapping,ConflictDetector,BusinessMemory};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
$path=config('database.connections.sqlite.database');
if(!app()->environment('testing')||config('database.default')!=='sqlite'||!is_string($path)||basename($path)!=='outraqhq-release.sqlite'||realpath(dirname($path))!==realpath(sys_get_temp_dir())||is_link($path)||!is_file($path)||config('database.connections.sqlite.url')){
    throw new RuntimeException('Disposable testing SQLite database in system temp directory required.');
}
if(DB::table('organizations')->exists()||DB::table('users')->exists()){throw new RuntimeException('Fixture requires an empty migrated database.');}
$password=getenv('RELEASE_TEST_PASSWORD');
if(!is_string($password)||strlen($password)<16){throw new RuntimeException('Provide an ephemeral RELEASE_TEST_PASSWORD.');}
$out=DB::transaction(function()use($password){
    $org=Organization::create(['name'=>'Synthetic Release Workspace','slug'=>'release-a']);
    $foreign=Organization::create(['name'=>'Synthetic Foreign Workspace','slug'=>'release-b']);
    $user=function($org,$role,$email)use($password){
        $u=new User(['name'=>'Synthetic '.$role,'email'=>$email,'password'=>$password]);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->email_verified_at=now();$u->save();return $u;
    };
    $owner=$user($org,'owner','owner@release.example');
    $viewer=$user($org,'viewer','viewer@release.example');
    $other=$user($foreign,'owner','foreign@release.example');
    $today=now()->utc()->startOfDay();
    $project=DB::table('projects')->insertGetId(['organization_id'=>$org->id,'name'=>'Synthetic Delivery','status'=>'active']);
    $foreignProject=DB::table('projects')->insertGetId(['organization_id'=>$foreign->id,'name'=>'Foreign confidential fixture','status'=>'active']);
    for($i=0;$i<20;$i++){
        DB::table('tasks')->insert(['project_id'=>$project,'assigned_to'=>$owner->id,'assigned_by'=>$owner->id,'title'=>'Synthetic task '.($i+1),'status'=>$i<10?'pending':'completed','due_date'=>$today->copy()->subDay()->toDateString()]);
    }
    $goal=BusinessGoal::create(['organization_id'=>$org->id,'created_by'=>$owner->id,'title'=>'Synthetic backlog target','metric'=>'overdue_tasks','direction'=>'at_most','target'=>5,'due_date'=>$today->copy()->subDay()->toDateString(),'status'=>'active']);
    for($i=1;$i<=60;$i++){
        BusinessGoalObservation::create(['business_goal_id'=>$goal->id,'recorded_by'=>$owner->id,'observed_value'=>2,'assessment'=>'target_met','coverage'=>'observed_records','captured_at'=>$today->copy()->subDays($i)->addHour()]);
    }
    BusinessGoal::create(['organization_id'=>$foreign->id,'created_by'=>$other->id,'title'=>'Foreign confidential goal','metric'=>'overdue_tasks','direction'=>'at_most','target'=>0,'due_date'=>$today->toDateString(),'status'=>'active']);
    $c=ToolConnection::create(['organization_id'=>$org->id,'driver'=>'github','resource'=>'synthetic/repository','credential'=>'synthetic-not-a-real-token']);
    $s=WebhookSource::create(['organization_id'=>$org->id,'name'=>'Synthetic events','public_id'=>(string)Str::uuid(),'secret'=>bin2hex(random_bytes(32)),'mapping'=>['external_id'=>'id','kind'=>'kind','occurred_at'=>'at']]);
    $e=IntegrationEvent::create(['tool_connection_id'=>$c->id,'external_id'=>'synthetic-shared','kind'=>'created','occurred_at'=>$today->copy()->subHour(),'metadata'=>[]]);
    $w=WebhookEvent::create(['webhook_source_id'=>$s->id,'external_id'=>'synthetic-shared','kind'=>'completed','occurred_at'=>$today->copy()->subHours(2)]);
    for($i=0;$i<100;$i++){WebhookEvent::create(['webhook_source_id'=>$s->id,'external_id'=>'synthetic-'.$i,'kind'=>'task.created','occurred_at'=>$today->copy()->subDays(1+$i%7)]);}
    $mapping=app(EntityMapping::class);
    $entity=$mapping->create($owner,['name'=>'Synthetic entity','type'=>'process']);
    foreach([['connection',$c->id],['webhook_source',$s->id],['poll_event',$e->id],['webhook_event',$w->id]] as [$type,$id]){
        $mapping->link($owner,$entity,['record_type'=>$type,'record_id'=>$id,'relationship'=>'related_to']);
    }
    app(ConflictDetector::class)->addComparison($owner,$entity,['left_type'=>'connection','left_id'=>$c->id,'right_type'=>'webhook_source','right_id'=>$s->id]);
    $memory=app(BusinessMemory::class);
    for($i=0;$i<6;$i++){
        $d=$memory->create($owner,['title'=>'Synthetic decision '.$i,'rationale'=>'Synthetic validation','intended_outcome'=>'Reduce backlog','review_due_date'=>$today->toDateString(),'finding_key'=>'overdue_tasks']);
        if($i<5){$memory->review($owner,$d->id,['outcome'=>$i<3?'achieved':'partial','notes'=>'Synthetic outcome']);}
    }
    return ['project'=>$project,'foreignProject'=>$foreignProject,'goal'=>$goal->id,'entity'=>$entity,'expectedOverdue'=>10];
});
echo json_encode($out,JSON_THROW_ON_ERROR)."\n";
