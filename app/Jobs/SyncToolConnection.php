<?php
namespace App\Jobs;
use App\FluxConnect\SyncEngine;
use App\Models\SyncRun;
use App\Models\ToolConnection;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;
final class SyncToolConnection implements ShouldQueue {
    use Queueable;
    public int $tries=1;
    public int $timeout=45;
    public bool $failOnTimeout=true;
    public function __construct(public int $organizationId, public int $connectionId, public int $runId) {}
    private function scoped() {
        return SyncRun::whereKey($this->runId)->where('tool_connection_id',$this->connectionId)
            ->whereIn('tool_connection_id',ToolConnection::where('organization_id',$this->organizationId)->select('id'));
    }
    public function handle(SyncEngine $engine): void {
        if (!$this->scoped()->where('status','queued')->update(['status'=>'running','started_at'=>now()])) { return; }
        try {
            $count=$engine->sync($this->organizationId,$this->connectionId);
            $this->scoped()->where('status','running')->update(['status'=>'succeeded','event_count'=>$count,'finished_at'=>now()]);
        } catch (\DomainException $e) {
            $this->failRun($e->getMessage()==='event_quota'?'event_quota':'sync_failed');
        } catch (Throwable) {
            // Never persist provider bodies, credentials or raw exception text.
            $this->failRun('sync_failed');
        }
    }
    public function failed(?Throwable $exception): void { $this->failRun('worker_failed'); }
    private function failRun(string $code): void {
        $this->scoped()->whereIn('status',['queued','running'])->update(['status'=>'failed','error_code'=>$code,'finished_at'=>now()]);
    }
}
