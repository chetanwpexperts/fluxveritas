<?php
namespace App\FluxConnect;
use App\Models\ToolConnection;
use App\Models\SyncRun;
use Illuminate\Support\Facades\DB;
final class ScheduleEngine {
    public function recover(): int {
        // Worker timeout is 45 seconds. Allow a conservative margin for crashes.
        $running=SyncRun::where('status','running')->where('started_at','<',now()->subMinutes(10))
            ->update(['status'=>'failed','error_code'=>'stale_worker','finished_at'=>now()]);
        $queued=SyncRun::where('status','queued')->where('created_at','<',now()->subHours(2))
            ->update(['status'=>'failed','error_code'=>'stale_queue','finished_at'=>now()]);
        return $running+$queued;
    }
    public function dispatchDue(SyncDispatcher $dispatcher): int {
        $count=0;
        // Bounded work per scheduler invocation, oldest due first.
        $due=ToolConnection::where('auto_sync',true)->where('next_sync_at','<=',now())
            ->whereIn('organization_id',\Illuminate\Support\Facades\DB::table('organizations')->whereNull('suspended_at')->select('id'))
            ->orderBy('next_sync_at')->orderBy('id')->limit(100)->get(['id','organization_id']);
        foreach ($due as $connection) {
            try {
                $run=$dispatcher->enqueue($connection->organization_id,$connection->id,true);
                if ($run) { $count++; }
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                // Disconnected while scanning.
            }
        }
        return $count;
    }
}
