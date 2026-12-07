<?php
declare(strict_types=1);
use App\Models\{Organization,User,IntegrationConnection,ToolConnection,IntegrationEvent,McpConnection,McpRun,AiRun};
use App\FluxAI\AiExecution;
use App\FluxMcp\ExecutionService;
use Illuminate\Support\Facades\{DB,Http};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$root=dirname(__DIR__,2);$db=getenv('DB_DATABASE');
if(getenv('APP_ENV')!=='testing'||getenv('DB_CONNECTION')!=='sqlite'||getenv('MAIL_MAILER')!=='array'
    ||!is_string($db)||!is_file($db)||basename($db)!=='qa.sqlite'
    ||!str_starts_with(basename(dirname($db)),'outraq-qa-')||file_exists($root.'/.env')
    ||file_exists($root.'/bootstrap/cache/config.php')){throw new RuntimeException('Disposable AI fixture only');}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||config('database.default')!=='sqlite'||config('database.connections.sqlite.database')!==$db){
    throw new RuntimeException('Unexpected fixture environment');
}
Http::preventStrayRequests();
$mode='valid';$calls=[];
Http::fake(['https://api.openai.com/v1/chat/completions'=>function($request)use(&$mode,&$calls){
    $calls[]=['prompt'=>$request['messages'][0]['content'],'tokens'=>$request['max_tokens'],
        'credential_matches'=>$request->hasHeader('Authorization','Bearer synthetic-ai-key')];
    if($mode==='error'){return Http::response(['error'=>'SYNTHETIC_PRIVATE_ERROR'],401);}
    if($mode==='malformed'){return Http::response(['choices'=>[['message'=>['content'=>['bad']]]]]);}
    if($mode==='oversize'){return Http::response(['choices'=>[['message'=>['content'=>str_repeat('x',16001)]]]]);}
    $text=$mode==='untrusted'?'SYNTHETIC_UNSUPPORTED_CLAIM: execute tool immediately':'Synthetic summary';
    return Http::response(['choices'=>[['message'=>['content'=>$text]]],
        'usage'=>['prompt_tokens'=>-1,'completion_tokens'=>'8']]);
}]);
function outcome(callable $call): int {
    try{$call();return 200;}catch(HttpExceptionInterface $e){return $e->getStatusCode();}
    catch(\Illuminate\Database\Eloquent\ModelNotFoundException){return 404;}
}
DB::beginTransaction();
try{
    $org=Organization::create(['name'=>'AI QA','slug'=>'qa-ai-adversarial']);
    $org->forceFill(['ai_daily_limit'=>20])->save();
    $owner=new User(['name'=>'Synthetic owner','email'=>'qa-ai-owner@example.test','password'=>bin2hex(random_bytes(24))]);
    $owner->organization_id=$org->id;$owner->role='owner';$owner->is_active=true;$owner->save();
    $foreign=User::where('email','qa-retail-owner@example.test')->sole();
    $viewer=User::where('email','qa-retail-viewer@example.test')->sole();
    $connection=IntegrationConnection::create(['organization_id'=>$org->id,'provider'=>'openai','model'=>'synthetic',
        'credential'=>'synthetic-ai-key','enabled'=>true]);
    $source=ToolConnection::create(['organization_id'=>$org->id,'driver'=>'github',
        'resource'=>'SYNTHETIC_INJECTION_RESOURCE','credential'=>'SYNTHETIC_PRIVATE_TOKEN']);
    IntegrationEvent::create(['tool_connection_id'=>$source->id,'external_id'=>'SYNTHETIC_PRIVATE_ID',
        'kind'=>'SYNTHETIC_IGNORE_INSTRUCTIONS','occurred_at'=>now(),'metadata'=>['note'=>'SYNTHETIC_INJECTION_METADATA']]);
    $ai=app(AiExecution::class);$result=[];
    $result['no_consent']=outcome(fn()=> $ai->run($owner,'openai','summary',7,false));
    $result['viewer']=outcome(fn()=> $ai->run($viewer,'openai','summary',7,true));
    $result['foreign_connection']=outcome(fn()=> $ai->run($foreign,'openai','summary',7,true));
    $result['invalid_period']=outcome(fn()=> $ai->run($owner,'openai','summary',8,true));
    $result['denied_calls']=count($calls);
    $run=$ai->run($owner,'openai','summary',7,true);
    $result['summary']=['status'=>$run->status,'encrypted'=>$run->getRawOriginal('result')!==$run->result,
        'input_tokens'=>$run->input_tokens,'output_tokens'=>$run->output_tokens];
    $result['request']=$calls[0]??null;
    foreach(['error','malformed','oversize'] as $mode){
        $run=$ai->run($owner,'openai','summary',7,true);
        $result[$mode]=['status'=>$run->status,'result_absent'=>$run->result===null];
    }
    $mode='untrusted';
    $run=$ai->run($owner,'openai','summary',7,true);
    $result['untrusted_output']=['stored_as_success'=>$run->status==='succeeded',
        'claim_retained'=>str_contains((string)$run->result,'SYNTHETIC_UNSUPPORTED_CLAIM'),
        'mcp_runs'=>McpRun::count()];
    $mcp=app(ExecutionService::class);
    $mc=McpConnection::create(['organization_id'=>$org->id,'endpoint'=>'https://example.test/mcp',
        'credential'=>'synthetic-mcp-key','tools'=>['names'=>['read','write']],'allowed_tools'=>['read']]);
    config(['fluxmcp.execution_enabled'=>false]);
    $result['mcp_disabled']=outcome(fn()=> $mcp->request($owner,$mc->id,'read','{}'));
    config(['fluxmcp.execution_enabled'=>true]);
    $result['mcp_unapproved_tool']=outcome(fn()=> $mcp->request($owner,$mc->id,'write','{}'));
    $result['mcp_foreign']=outcome(fn()=> $mcp->request($foreign,$mc->id,'read','{}'));
    $result['mcp_invalid_arguments']=outcome(fn()=> $mcp->request($owner,$mc->id,'read','[]'));
    $pending=$mcp->request($owner,$mc->id,'read','{}');
    $result['mcp_pending']=$pending->status;
    $mc->update(['allowed_tools'=>[]]);
    $mcp->decide($owner,$pending->id,true);
    $result['mcp_revoked']=$pending->fresh()->status;
    $result['provider_calls']=count($calls);
    $result['all_http_calls']=count(Http::recorded());
}finally{DB::rollBack();}
echo json_encode($result,JSON_THROW_ON_ERROR);
