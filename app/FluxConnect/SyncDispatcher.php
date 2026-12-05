<?php
namespace App\FluxConnect;
use App\Jobs\SyncToolConnection;
use App\Models\SyncRun;
use App\Models\ToolConnection;
use Illuminate\Support\Facades\DB;
final class SyncDispatcher {
    public function enqueue(int $organizationId,int $connectionId): SyncRun {
        [$run,$created]=DB::transaction(function() use ($organizationId,$connectionId) {
            $connection=ToolConnection::where('organization_id',$organizationId)->lockForUpdate()->findOrFail($connectionId);
            $active=SyncRun::where('tool_connection_id',$connection->id)->whereIn('status',['queued','running'])->first();
            if ($active) { return [$active,false]; }
            return [SyncRun::create(['tool_connection_id'=>$connection->id,'status'=>'queued']),true];
        });
        if ($created) {
            try { SyncToolConnection::dispatch($organizationId,$connectionId,$run->id); }
            catch (\Throwable) {
                SyncRun::whereKey($run->id)->where('status','queued')->update(['status'=>'failed','error_code'=>'dispatch_failed','finished_at'=>now()]);
            }
        }
        return $run->fresh() ?? $run;
    }
}
