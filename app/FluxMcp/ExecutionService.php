<?php
namespace App\FluxMcp;
use App\Models\McpConnection;
use App\Models\McpRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class ExecutionService {
    public function __construct(private DiscoveryClient $client){}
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
        return hash('sha256',json_encode([$connection->endpoint,$connection->getRawOriginal('credential'),$connection->tools,$connection->allowed_tools],JSON_THROW_ON_ERROR));
    }
    public function allowed(McpConnection $connection,string $tool): bool{
        return in_array($tool,$connection->allowed_tools??[],true)&&in_array($tool,$connection->tools['names']??[],true);
    }
    public function request(User $user,int $id,string $tool,string $arguments): McpRun{
        $org=$this->authorize($user);
        abort_if(strlen($arguments)>8192,422);
        try{$decoded=json_decode($arguments,false,16,JSON_THROW_ON_ERROR);}
        catch(\JsonException){abort(422,'Arguments must be a JSON object.');}
        abort_unless($decoded instanceof \stdClass,422,'Arguments must be a JSON object.');
        return DB::transaction(function()use($org,$user,$id,$tool,$decoded){
            $connection=McpConnection::where('organization_id',$org)->lockForUpdate()->findOrFail($id);
            abort_unless($this->allowed($connection,$tool),403,'Tool not authorized.');
            abort_if(McpRun::where('mcp_connection_id',$id)->whereIn('status',['awaiting_approval','running'])->count()>=10,429,'Too many pending runs.');
            return McpRun::create(['mcp_connection_id'=>$id,'tool'=>$tool,'arguments'=>json_encode($decoded,JSON_THROW_ON_ERROR),
                'configuration_digest'=>$this->digest($connection),'status'=>'awaiting_approval','requested_by'=>$user->id]);
        });
    }
    public function decide(User $user,int $id,bool $approve): void{
        $org=$this->authorize($user);
        $initial=$this->scoped($org)->findOrFail($id);
        $prepared=DB::transaction(function()use($org,$user,$initial,$approve){
            $connection=McpConnection::where('organization_id',$org)->lockForUpdate()->findOrFail($initial->mcp_connection_id);
            $run=$this->scoped($org)->lockForUpdate()->findOrFail($initial->id);
            abort_unless($run->status==='awaiting_approval',409);
            if(!$approve){$run->update(['status'=>'rejected','finished_at'=>now()]);return null;}
            if(!$this->allowed($connection,$run->tool)||!hash_equals($run->configuration_digest,$this->digest($connection))){
                $run->update(['status'=>'cancelled','finished_at'=>now()]);return null;
            }
            $run->update(['status'=>'running','approved_by'=>$user->id,'approved_at'=>now()]);
            return [$connection,$run];
        });
        if(!$prepared){return;}
        [$connection,$run]=$prepared;
        // Never automatically retry an external call. A transport failure may have applied side effects.
        try{
            $current=McpConnection::where('organization_id',$org)->findOrFail($connection->id);
            if(!$this->enabled()||!$this->allowed($current,$run->tool)||!hash_equals($run->configuration_digest,$this->digest($current))){
                $run->update(['status'=>'cancelled','finished_at'=>now()]);return;
            }
            $result=$this->client->call($current,$run->tool,json_decode($run->arguments,false,16,JSON_THROW_ON_ERROR));
            $run->update(['status'=>($result['isError']??false)?'tool_error':'succeeded','result'=>json_encode($result,JSON_THROW_ON_ERROR),'finished_at'=>now()]);
        }catch(\Throwable){
            $run->update(['status'=>'outcome_unknown','finished_at'=>now()]);
        }
    }
}
