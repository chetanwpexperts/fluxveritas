<?php
namespace App\Portal;
use App\Models\User;
use App\Modules\Evidence\Contracts\ObservationProvenance;
use App\FluxIntelligence\EventFeed;
use Illuminate\Support\Facades\DB;

/** Deterministic findings, never inferred employee performance or causation. */
final class EvidenceEngine {
    public function __construct(private ProjectAccess $access,private EventFeed $feed,private ObservationProvenance $provenance){}
    public function scan(User $user): array {
        abort_unless($user->is_active&&$user->organization_id,403);
        $org=(int)$user->organization_id;
        $now=now()->utc();$today=$now->toDateString();
        $findings=[];
        $projects=$this->access->projects($user)->where('status','active');
        $overdue=DB::table('tasks')->whereIn('project_id',$projects->select('id'))
            ->whereIn('status',['pending','in_progress'])->where('due_date','<',$today);
        $count=(clone $overdue)->count();
        if($count){
            $records=(clone $overdue)->orderBy('due_date')->orderBy('id')->limit(10)->get(['id','project_id','title','due_date']);
            $findings[]=$this->finding('overdue_tasks','Review overdue project tasks','attention',$count,
                'Open tasks in accessible active projects with due dates before '.$today.' UTC.',
                'Review deadlines, blockers and scope with the project team. Do not infer individual performance from overdue counts.',
                'tasks',$records->map(fn($r)=>['identity'=>['record_id'=>(int)$r->id],'reference'=>'Task #'.$r->id,'label'=>$r->title,'detail'=>'Due '.$r->due_date,'url'=>route('projects.show',$r->project_id)])->all());
        }
        if($user->role==='owner'){
            $connections=DB::table('tool_connections')->where('organization_id',$org);
            $latest=DB::table('sync_runs')->whereIn('tool_connection_id',(clone $connections)->select('id'))->selectRaw('max(id)')->groupBy('tool_connection_id');
            $failed=DB::table('sync_runs as s')->join('tool_connections as c','c.id','=','s.tool_connection_id')
                ->where('c.organization_id',$org)->whereIn('s.id',$latest)->where('s.status','failed');
            $count=(clone $failed)->count();
            if($count){
                $records=(clone $failed)->orderByDesc('s.id')->limit(10)->get(['s.id','c.id as connection_id','c.driver','c.resource','s.created_at']);
                $findings[]=$this->finding('sync_failures','Review failed integrations','attention',$count,
                    'Latest retained run (highest run ID) for each polling connection is failed.',
                    'Inspect connection status, credentials and provider availability. Imported activity may be incomplete; failure is not proof of a provider outage.',
                    'sync_runs',$records->map(fn($r)=>['identity'=>['record_id'=>(int)$r->id],'reference'=>'Run #'.$r->id,'label'=>$r->driver.' — '.$r->resource,'detail'=>'Created '.$r->created_at,'url'=>route('tools.detail',$r->connection_id)])->all());
            }
            $unverified=(clone $connections)->whereNull('last_synced_at');
            $count=(clone $unverified)->count();
            if($count){
                $records=(clone $unverified)->orderBy('id')->limit(10)->get(['id','driver','resource']);
                $findings[]=$this->finding('unverified_connections','Verify data sources','coverage',$count,
                    'Polling connections without a recorded successful sync since their current configuration was saved.',
                    'Run an authorized verification sync before relying on imported activity.',
                    'tool_connections',$records->map(fn($r)=>['identity'=>['record_id'=>(int)$r->id],'reference'=>'Connection #'.$r->id,'label'=>$r->driver.' — '.$r->resource,'detail'=>'No recorded successful sync','url'=>route('tools.detail',$r->id)])->all());
            }
            $pending=DB::table('workflow_runs as w')->join('workflows as f','f.id','=','w.workflow_id')->join('business_rules as r','r.id','=','f.business_rule_id')
                ->where('r.organization_id',$org)->where('w.status','awaiting_approval');
            $count=(clone $pending)->count();
            if($count){
                $records=(clone $pending)->orderBy('w.id')->limit(10)->get(['w.id','w.created_at','f.name']);
                $findings[]=$this->finding('pending_approvals','Review outstanding decisions','attention',$count,
                    'Internal workflow runs currently awaiting owner approval.',
                    'Review the originating alert and approve or reject only after checking the business context.',
                    'workflow_runs',$records->map(fn($r)=>['identity'=>['record_id'=>(int)$r->id],'reference'=>'Run #'.$r->id,'label'=>$r->name,'detail'=>'Created '.$r->created_at,'url'=>route('workflows.index')])->all());
            }
        }
        if(Permissions::allows($user,'analytics.read')){
            // Compare complete UTC days only: never compare a partial current day with a full day.
            $end=$now->copy()->startOfDay();
            $currentStart=$end->copy()->subDays(7);$previousStart=$end->copy()->subDays(14);
            $base=$this->feed->query($org);
            $current=(clone $base)->where('occurred_at','>=',$currentStart)->where('occurred_at','<',$end)->count();
            $previous=(clone $base)->where('occurred_at','>=',$previousStart)->where('occurred_at','<',$currentStart)->count();
            if($previous>=10&&$current*2<=$previous){
                $findings[]=$this->finding('activity_drop','Observed activity has decreased','coverage',$current,
                    'Observed events fell by at least half between two complete seven-day UTC windows; prior window contained at least 10 events.',
                    'Check source coverage, synchronization and expected activity. This comparison does not establish a business slowdown or reduced productivity.',
                    'event_feed',[
                        ['identity'=>['start'=>$previousStart->toDateString(),'end'=>$currentStart->toDateString()],'reference'=>'Previous window','label'=>$previousStart->toDateString().' to '.$currentStart->copy()->subDay()->toDateString(),'detail'=>$previous.' observed events','url'=>route('intelligence.index',['days'=>30])],
                        ['identity'=>['start'=>$currentStart->toDateString(),'end'=>$end->toDateString()],'reference'=>'Latest complete window','label'=>$currentStart->toDateString().' to '.$end->copy()->subDay()->toDateString(),'detail'=>$current.' observed events','url'=>route('intelligence.index',['days'=>30])],
                    ]);
            }
        }
        foreach($findings as &$finding){
            foreach($finding['records'] as &$record){
                $record['provenance']=$this->provenance->describe($org,$finding['source'],$record['identity'],
                    $record['label'],$record['detail'],\DateTimeImmutable::createFromInterface($now));
                unset($record['identity']);
            }
            unset($record);
        }
        unset($finding);
        return ['generated_at'=>$now->toIso8601String(),'findings'=>$findings];
    }
    private function finding(string $key,string $title,string $category,int $count,string $method,string $recommendation,string $source,array $records): array {
        return compact('key','title','category','count','method','recommendation','source','records');
    }
}
