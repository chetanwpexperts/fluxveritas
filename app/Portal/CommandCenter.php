<?php
namespace App\Portal;
use App\Models\User;
use App\FluxIntelligence\EventFeed;
use Illuminate\Support\Facades\DB;
final class CommandCenter {
    public function __construct(private ProjectAccess $access,private EventFeed $feed){}
    public function snapshot(User $user,int $period=7): array {
        $org=(int)$user->organization_id;
        $active=$this->access->projects($user)->where('status','active');
        $tasks=DB::table('tasks')->whereIn('project_id',(clone $active)->select('id'))->whereIn('status',['pending','in_progress']);
        $overdue=(clone $tasks)->whereNotNull('due_date')->where('due_date','<',now()->utc()->toDateString());
        $result=['generated_at'=>now()->utc()->toIso8601String(),
            'active_projects'=>(clone $active)->count(),
            'overdue_tasks'=>(clone $overdue)->count(),
            'due_tasks'=>(clone $tasks)->whereBetween('due_date',[now()->utc()->toDateString(),now()->utc()->addDays(7)->toDateString()])->count(),
            'overdue_items'=>(clone $overdue)->orderBy('due_date')->orderBy('id')->limit(8)->get(['project_id','title','due_date']),
            'activity'=>null,'operations'=>null];
        if(Permissions::allows($user,'analytics.read')){
            $today=now()->utc()->startOfDay();
            $base=$this->feed->period($org,$period);
            $days=(clone $base)->selectRaw('DATE(occurred_at) as day, count(*) as total')->groupByRaw('DATE(occurred_at)')->pluck('total','day');
            $trend=[];
            for($i=$period-1;$i>=0;$i--){
                $day=$today->copy()->subDays($i)->toDateString();
                $trend[]=['day'=>$day,'total'=>(int)($days[$day]??0)];
            }
            $result['activity']=['period'=>$period,'trend'=>$trend,'total'=>array_sum(array_column($trend,'total')),
                'sources'=>(clone $base)->select('source_type')->selectRaw('count(*) as total')->groupBy('source_type')->orderBy('source_type')->get()];
        }
        if($user->role==='owner'){
            $connections=DB::table('tool_connections')->where('organization_id',$org);
            $latest=DB::table('sync_runs')->whereIn('tool_connection_id',(clone $connections)->select('id'))->selectRaw('max(id)')->groupBy('tool_connection_id');
            $failed=DB::table('sync_runs')->whereIn('sync_runs.id',$latest)->where('sync_runs.status','failed');
            $alerts=DB::table('business_alerts as a')->join('business_rules as r','r.id','=','a.business_rule_id')->where('r.organization_id',$org)->whereNull('a.acknowledged_at');
            $runs=DB::table('workflow_runs as w')->join('workflows as f','f.id','=','w.workflow_id')->join('business_rules as r','r.id','=','f.business_rule_id')->where('r.organization_id',$org);
            $result['operations']=[
                'connections'=>(clone $connections)->count(),
                'unverified'=>(clone $connections)->whereNull('last_synced_at')->count(),
                'webhooks'=>DB::table('webhook_sources')->where('organization_id',$org)->count(),
                'failed_syncs'=>(clone $failed)->count(),
                'open_alerts'=>(clone $alerts)->count(),
                'approvals'=>(clone $runs)->where('w.status','awaiting_approval')->count(),
                'queued'=>(clone $runs)->where('w.status','queued')->count(),
                'failed_connections'=>(clone $failed)->join('tool_connections as c','c.id','=','sync_runs.tool_connection_id')->where('c.organization_id',$org)->orderByDesc('sync_runs.id')->limit(8)->get(['c.id','c.driver','c.resource','sync_runs.created_at']),
                'alerts'=>(clone $alerts)->orderByDesc('a.id')->limit(8)->get(['r.name','a.observed_count','a.created_at']),
                'pending'=>(clone $runs)->where('w.status','awaiting_approval')->orderByDesc('w.id')->limit(8)->get(['f.name','w.id','w.created_at'])
            ];
        }
        return $result;
    }
}
