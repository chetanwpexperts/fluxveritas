<?php
namespace App\FluxConnect;
use App\Jobs\SyncToolConnection;
use App\Portal\ResourceLimits;
use App\Models\SyncRun;
use App\Models\ToolConnection;
use Illuminate\Support\Facades\DB;
final class SyncDispatcher {
    public function enqueue(int $organizationId,int $connectionId,bool $scheduled=false): ?SyncRun {
        [$run,$created]=DB::transaction(function() use ($organizationId,$connectionId,$scheduled) {
            ResourceLimits::lock($organizationId);
            $connection=ToolConnection::where('organization_id',$organizationId)->lockForUpdate()->findOrFail($connectionId);
            if ($scheduled) {
                if (!$connection->auto_sync || !$connection->next_sync_at || $connection->next_sync_at->isFuture()) { return [null,false]; }
                $connection->update(['next_sync_at'=>now()->addHour()]);
            }
            $active=SyncRun::where('tool_connection_id',$connection->id)->whereIn('status',['queued','running'])->first();
            if ($active) { return [$active,false]; }
            $today=SyncRun::whereIn('tool_connection_id',ToolConnection::where('organization_id',$organizationId)->select('id'))
                ->where('created_at','>=',now()->utc()->startOfDay())->count();
            if($today>=ResourceLimits::limit('daily_syncs',$organizationId)){return [null,false];}
            return [SyncRun::create(['tool_connection_id'=>$connection->id,'status'=>'queued']),true];
        });
        if (!$run) { return null; }
        if ($created) {
            try { SyncToolConnection::dispatch($organizationId,$connectionId,$run->id); }
            catch (\Throwable) {
                SyncRun::whereKey($run->id)->where('status','queued')->update(['status'=>'failed','error_code'=>'dispatch_failed','finished_at'=>now()]);
            }
        }
        return $run->fresh() ?? $run;
    }
}
