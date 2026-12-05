<?php
namespace App\Portal;
use App\Models\User;
use App\FluxIntelligence\EventFeed;
use Illuminate\Support\Facades\DB;
final class BusinessAssistant {
    public function __construct(private ProjectAccess $access,private EventFeed $feed,private CommandCenter $center){}
    private const QUESTIONS=[
        'projects'=>['How many active projects do we have?','Show active projects','Active projects'],
        'overdue'=>['Which tasks are overdue?','Show overdue tasks','Overdue tasks'],
        'upcoming'=>['Which tasks are due in the next 7 days?','Show upcoming tasks','Upcoming tasks'],
        'events'=>['How many events in the last 7 days?','How many events in the last 30 days?','How many events in the last 90 days?','Show recent activity'],
        'sync'=>['Which integrations failed?','Show failed synchronizations','Failed syncs'],
        'alerts'=>['What alerts need attention?','Show open alerts','Open alerts'],
        'approvals'=>['What workflows need approval?','Show pending approvals','Pending approvals'],
        'overview'=>['What needs attention?','Show business overview','Business overview'],
    ];
    private function allowed(User $user,string $intent): bool {
        return match($intent){
            'events'=>Permissions::allows($user,'analytics.read'),
            'sync','alerts','approvals'=>$user->role==='owner',
            default=>true,
        };
    }
    public function examples(User $user): array {
        $out=[];
        foreach(self::QUESTIONS as $intent=>$questions){
            if($this->allowed($user,$intent)){$out[]=$questions[0];}
        }
        return $out;
    }
    private function normalize(string $question): string {
        return trim((string)preg_replace('/\s+/u',' ',rtrim(mb_strtolower(trim($question)),'?! .')));
    }
    public function answer(User $user,string $question): array {
        abort_unless($user->is_active&&$user->organization_id,403);
        $q=$this->normalize($question);$intent=null;$days=7;
        foreach(self::QUESTIONS as $key=>$questions){
            foreach($questions as $example){
                if($q===$this->normalize($example)){$intent=$key;break 2;}
            }
        }
        if($intent===null&&preg_match('/\A(?:how many (?:business )?events (?:in )?(?:the )?last|show (?:business )?activity for(?: the last)?) (7|30|90) days\z/D',$q,$matches)){$intent='events';$days=(int)$matches[1];}
        if($intent==='events'&&preg_match('/\b(7|30|90) days\b/',$q,$matches)){$days=(int)$matches[1];}
        $base=['at'=>now()->utc()->toIso8601String(),'title'=>'','message'=>'','rows'=>[],'links'=>[]];
        if(!$intent||!$this->allowed($user,$intent)){
            return array_replace($base,['title'=>'Question not supported','message'=>'Choose one of the available questions below. This assistant only answers supported read-only business questions within your permissions.']);
        }
        if(in_array($intent,['projects','overdue','upcoming'],true)){
            $projects=$this->access->projects($user)->where('status','active');
            if($intent==='projects'){
                $count=(clone $projects)->count();
                $rows=(clone $projects)->orderBy('name')->orderBy('id')->limit(10)->get(['id','name'])->map(fn($p)=>['label'=>$p->name,'detail'=>'Active project','url'=>route('projects.show',$p->id)])->all();
                return array_replace($base,['title'=>'Active projects','message'=>"$count accessible active projects.",'rows'=>$rows,'links'=>[['label'=>'All projects','url'=>route('projects.index')]]]);
            }
            $tasks=DB::table('tasks')->whereIn('project_id',$projects->select('id'))->whereIn('status',['pending','in_progress'])->whereNotNull('due_date');
            $today=now()->utc()->toDateString();
            if($intent==='overdue'){$tasks->where('due_date','<',$today);}else{$tasks->whereBetween('due_date',[$today,now()->utc()->addDays(7)->toDateString()]);}
            $count=(clone $tasks)->count();
            $rows=$tasks->orderBy('due_date')->orderBy('id')->limit(10)->get(['title','due_date','project_id'])->map(fn($t)=>['label'=>$t->title,'detail'=>'Due '.$t->due_date,'url'=>route('projects.show',$t->project_id)])->all();
            return array_replace($base,['title'=>$intent==='overdue'?'Overdue tasks':'Upcoming tasks','message'=>"$count open tasks in accessible active projects. Dates use UTC.",'rows'=>$rows,'links'=>[['label'=>'Projects','url'=>route('projects.index')]]]);
        }
        if($intent==='events'){
            $summary=$this->feed->summary((int)$user->organization_id,$days);
            return array_replace($base,['title'=>'Observed activity','message'=>$summary['total']." events over the last $days UTC calendar days. Imported events do not measure employee productivity.",
                'rows'=>$summary['sources']->map(fn($s)=>['label'=>$s->source_type,'detail'=>(string)$s->total.' events'])->all(),'links'=>[['label'=>'Explore intelligence','url'=>route('intelligence.index',['days'=>$days])]]]);
        }
        $snapshot=$this->center->snapshot($user);$ops=$snapshot['operations'];
        if($intent==='sync'){
            return array_replace($base,['title'=>'Latest failed synchronizations','message'=>$ops['failed_syncs'].' connections have a failed latest run. This does not prove the remote service is down.',
                'rows'=>$ops['failed_connections']->map(fn($c)=>['label'=>$c->driver.' — '.$c->resource,'detail'=>(string)$c->created_at,'url'=>route('tools.detail',$c->id)])->all(),'links'=>[['label'=>'Manage connections','url'=>route('tools.index')]]]);
        }
        if($intent==='alerts'){
            return array_replace($base,['title'=>'Open alerts','message'=>$ops['open_alerts'].' unacknowledged alerts.','rows'=>$ops['alerts']->map(fn($a)=>['label'=>$a->name,'detail'=>'Observed count: '.$a->observed_count])->all(),'links'=>[['label'=>'Review alerts','url'=>route('rules.index')]]]);
        }
        if($intent==='approvals'){
            return array_replace($base,['title'=>'Pending approvals','message'=>$ops['approvals'].' workflow runs awaiting owner approval.','rows'=>$ops['pending']->map(fn($w)=>['label'=>$w->name,'detail'=>'Run #'.$w->id])->all(),'links'=>[['label'=>'Review workflows','url'=>route('workflows.index')]]]);
        }
        $rows=[['label'=>'Overdue tasks','detail'=>(string)$snapshot['overdue_tasks'],'url'=>route('projects.index')],['label'=>'Upcoming tasks','detail'=>(string)$snapshot['due_tasks'],'url'=>route('projects.index')]];
        if($ops!==null){
            $rows[]=['label'=>'Latest sync failures','detail'=>(string)$ops['failed_syncs'],'url'=>route('tools.index')];
            $rows[]=['label'=>'Unacknowledged alerts','detail'=>(string)$ops['open_alerts'],'url'=>route('rules.index')];
            $rows[]=['label'=>'Pending approvals','detail'=>(string)$ops['approvals'],'url'=>route('workflows.index')];
        }
        return array_replace($base,['title'=>'Business overview','message'=>'Current attention counts within your workspace permissions.','rows'=>$rows,'links'=>[['label'=>'Command center','url'=>route('dashboard')]]]);
    }
}
