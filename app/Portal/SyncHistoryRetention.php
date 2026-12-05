<?php
namespace App\Portal;
use Illuminate\Support\Facades\DB;
final class SyncHistoryRetention {
    public function run(int $org,bool $apply=false): int {
        return DB::transaction(function()use($org,$apply){
            ResourceLimits::lock($org);
            // Keep at least the latest run per connection and all active runs.
            $connections=DB::table('tool_connections')->where('organization_id',$org)->select('id');
            $latest=DB::table('sync_runs')->whereIn('tool_connection_id',clone $connections)->selectRaw('max(id) as latest_id')->groupBy('tool_connection_id')->pluck('latest_id');
            $ids=DB::table('sync_runs')->whereIn('tool_connection_id',$connections)
                ->whereIn('status',['succeeded','failed'])->where('finished_at','<',now()->subDays(max(90,ResourceLimits::limit('sync_history_days'))))
                ->whereNotIn('id',$latest)->orderBy('id')->limit(500)->pluck('id');
            if(!$apply){return $ids->count();}
            return DB::table('sync_runs')->whereIn('id',$ids)->whereIn('status',['succeeded','failed'])->delete();
        });
    }
}
