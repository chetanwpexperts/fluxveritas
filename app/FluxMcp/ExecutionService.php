<?php
namespace App\FluxMcp;
use App\Models\McpConnection;
use App\Models\McpRun;
use App\Models\User;
use App\Modules\Governance\Contracts\AgentActionLedger;
use App\Modules\Identity\Contracts\AgentRegistry;
use Illuminate\Support\Facades\DB;
final class ExecutionService {
    public const AGENT_SCOPE='external.execute';
    public function __construct(private DiscoveryClient $client,private AgentRegistry $agents,private AgentActionLedger $ledger,private \App\Portal\AutomationPause $pause,private \App\Portal\ApprovalNotices $notices){}
    public static function agentKey(int $connectionId): string{return 'mcp-connection-'.$connectionId;}
    public function enabled(): bool{return (bool)config('fluxmcp.execution_enabled',false);}
    public function scoped(int $org){
        return McpRun::whereIn('mcp_connection_id',McpConnection::where('organization_id',$org)->select('id'));
    }
    private function authorize(User $user): int{
        abort_unless($user->is_active&&$user->role==='owner'&&$user->organization_id,403);
        abort_unless($this->enabled(),403,'MCP execution is disabled.');
        return (int)$user->organization_id;
    }
    private function digest(McpConnection $connection): string {
        $parts=[$connection->endpoint,$connection->getRawOriginal('credential'),$connection->tools,$connection->allowed_tools];
        // Appended only when set, so digests of connections without an agent are unchanged.
        if($connection->agent_identity!==null){$parts[]=$connection->agent_identity;}
        return hash('sha256',json_encode($parts,JSON_THROW_ON_ERROR));
    }
    public function allowed(McpConnection $connection,string $tool): bool{
        return in_array($tool,$connection->allowed_tools??[],true)&&in_array($tool,$connection->tools['names']??[],true);
    }
    public function request(User $user,int $id,string $tool,string $arguments): McpRun{
        $org=$this->authorize($user);
        $this->pause->assertRunning($org);
        abort_if(strlen($arguments)>8192,422);
        try{$decoded=json_decode($arguments,false,16,JSON_THROW_ON_ERROR);}
        catch(\JsonException){abort(422,'Arguments must be a JSON object.');}
        abort_unless($decoded instanceof \stdClass,422,'Arguments must be a JSON object.');
        abort_unless($this->allowed(McpConnection::where('organization_id',$org)->findOrFail($id),$tool),403,'Tool not authorized.');
        $agent=$this->ensureAgent($org,$id,$user);
        $run=DB::transaction(function()use($org,$user,$id,$tool,$decoded,$agent){
            $connection=McpConnection::where('organization_id',$org)->lockForUpdate()->findOrFail($id);
            if($connection->agent_identity===null){$connection->update(['agent_identity'=>$agent]);}
            abort_unless($this->allowed($connection,$tool),403,'Tool not authorized.');
            abort_if(McpRun::where('mcp_connection_id',$id)->whereIn('status',['awaiting_approval','running'])->count()>=10,429,'Too many pending runs.');
            return McpRun::create(['mcp_connection_id'=>$id,'tool'=>$tool,'arguments'=>json_encode($decoded,JSON_THROW_ON_ERROR),
                'configuration_digest'=>$this->digest($connection),'status'=>'awaiting_approval','requested_by'=>$user->id,
                'risk'=>RiskPolicy::level($connection,$tool)]);
        });
        // Low-risk tools the owner opted in run on the owner's own request without a second click.
        // Every other check (permission, digest, pause, ledger) still applies inside decide().
        if($run->risk==='low'&&RiskPolicy::runsWithoutSecondClick(McpConnection::where('organization_id',$org)->findOrFail($id),$tool)){
            $this->decide($user,(int)$run->id,true,true,true);
        }
        $run=$run->fresh();
        if($run->status==='awaiting_approval'){
            $host=parse_url((string)McpConnection::where('organization_id',$org)->whereKey($id)->value('endpoint'),PHP_URL_HOST)?:'a remote server';
            $this->notices->record($org,'mcp',(int)$run->id,'AI tool “'.$run->tool.'” on '.$host,$run->risk);
        }
        return $run;
    }
    /**
     * $acknowledged: the approver confirmed reading a high-risk request.
     * $auto: internal low-risk policy path, re-verified under the connection lock.
     */
    public function decide(User $user,int $id,bool $approve,bool $acknowledged=false,bool $auto=false): void{
        $org=$this->authorize($user);
        // Rejecting stays possible while paused; approving waits for resume.
        if($approve){$this->pause->assertRunning($org);}
        $initial=$this->scoped($org)->findOrFail($id);
        $prepared=DB::transaction(function()use($org,$user,$initial,$approve,$acknowledged,$auto){
            $connection=McpConnection::where('organization_id',$org)->lockForUpdate()->findOrFail($initial->mcp_connection_id);
            $run=$this->scoped($org)->lockForUpdate()->findOrFail($initial->id);
            abort_unless($run->status==='awaiting_approval',409);
            if(!$approve){$run->update(['status'=>'rejected','finished_at'=>now()]);return null;}
            if($auto&&!RiskPolicy::runsWithoutSecondClick($connection,$run->tool)){return null;}
            abort_if($run->risk==='high'&&!$acknowledged,422,'Confirm that you have read this high-risk request before approving it.');
            if(!$this->allowed($connection,$run->tool)||!hash_equals($run->configuration_digest,$this->digest($connection))){
                $run->update(['status'=>'cancelled','finished_at'=>now()]);return null;
            }
            $run->update(['status'=>'running','approved_by'=>$user->id,'approved_at'=>now(),'auto_approved'=>$auto]);
            return [$connection,$run];
        });
        if(!$prepared){return;}
        [$connection,$run]=$prepared;
        if($connection->agent_identity!==null){
            // Recorded before any external call; a denied decision means nothing is sent.
            $entry=$this->ledger->attempt($org,$connection->agent_identity,self::AGENT_SCOPE,'mcp.tool_call','mcp_run',(int)$run->id,(int)$user->id);
            $run->update(['ledger_sequence'=>$entry['sequence']]);
            if($entry['decision']!=='allowed'){$run->update(['status'=>'cancelled','finished_at'=>now()]);return;}
        }
        // Never automatically retry an external call. A transport failure may have applied side effects.
        try{
            $current=McpConnection::where('organization_id',$org)->findOrFail($connection->id);
            if(!$this->enabled()||$this->pause->paused($org)||!$this->allowed($current,$run->tool)||!hash_equals($run->configuration_digest,$this->digest($current))){
                $run->update(['status'=>'cancelled','finished_at'=>now()]);return;
            }
            $result=$this->client->call($current,$run->tool,json_decode($run->arguments,false,16,JSON_THROW_ON_ERROR));
            $run->update(['status'=>($result['isError']??false)?'tool_error':'succeeded','result'=>json_encode($result,JSON_THROW_ON_ERROR),'finished_at'=>now()]);
        }catch(\Throwable){
            $run->update(['status'=>'outcome_unknown','finished_at'=>now()]);
        }
    }
    /**
     * Every connection acts as its own agent identity (kind mcp_client, scope
     * external.execute), registered on first use with the requesting owner as sponsor.
     * Done outside the run transaction so the organization lock taken by registration
     * never nests inside a connection lock.
     */
    private function ensureAgent(int $org,int $connectionId,User $user): string{
        $identity=$this->agents->identityFor($org,self::agentKey($connectionId));
        if($this->agents->find($org,$identity)===null){
            try{
                $this->agents->register($org,self::agentKey($connectionId),'MCP connection #'.$connectionId,'mcp_client',[self::AGENT_SCOPE],(int)$user->id,(int)$user->id);
            }catch(\LogicException $e){
                // A concurrent first request registered it; anything else is a real failure.
                if($this->agents->find($org,$identity)===null){throw $e;}
            }
        }
        return $identity;
    }
}
