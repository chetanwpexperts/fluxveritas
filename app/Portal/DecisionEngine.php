<?php
namespace App\Portal;
use App\Models\User;
final class DecisionEngine {
    private const METRIC_MAP=['overdue_tasks'=>'overdue_tasks','sync_failures'=>'failed_syncs','pending_approvals'=>'pending_approvals','activity_drop'=>'observed_events'];
    public function __construct(private EvidenceEngine $evidence,private BusinessGoals $goals,private EntityMapping $entities,private ConflictDetector $conflicts,private OutcomeLearning $learning){}
    public function analyze(User $user,int $page=1): array {
        $goalScope=$this->goals->scope($user);
        $scan=$this->evidence->scan($user);
        $goals=$goalScope->where('status','active')->orderBy('id')->limit(100)->get();
        $measurements=[];$assessments=[];$recommendations=[];
        foreach($goals as $goal){
            $measurement=$measurements[$goal->metric]??=$this->goals->measure($user,$goal->metric);
            $assessment=$this->goals->assess($goal,$measurement);
            $assessments[$goal->id]=['id'=>$goal->id,'title'=>$goal->title,'metric'=>$goal->metric,'target'=>$goal->target,'observed'=>$measurement['observed_value'],'coverage'=>$measurement['coverage'],'assessment'=>$assessment,'due'=>$goal->due_date->toDateString()];
        }
        $represented=[];
        foreach($scan['findings'] as $finding){
            $related=array_values(array_filter($assessments,fn($g)=>$g['metric']===(self::METRIC_MAP[$finding['key']]??null)));
            $coverage=$finding['category']==='coverage';
            $pastDue=collect($related)->contains(fn($g)=>$g['assessment']==='past_due');
            $priority=$coverage?1:($pastDue?0:2);
            $reason=$coverage?'Verify data coverage before relying on conclusions.':($pastDue?'A related operational goal has a recorded target gap after its deadline.':'An observed operational condition requires review.');
            foreach($related as $g){
                // Coverage signals are not a substitute for reviewing missed targets.
                if(!$coverage&&in_array($g['assessment'],['below_target','past_due'],true)){$represented[$g['id']]=true;}
            }
            $recommendations[]=['key'=>'evidence:'.$finding['key'],'priority'=>$priority,'reason'=>$reason,'title'=>$finding['title'],'method'=>$finding['method'],'action'=>$finding['recommendation'],'count'=>$finding['count'],'records'=>$finding['records'],'goals'=>$related,'url'=>route('evidence.index'),'finding_key'=>$finding['key']];
        }
        foreach($assessments as $g){
            if(isset($represented[$g['id']])||$g['assessment']==='target_met'){continue;}
            $unknown=in_array($g['assessment'],['unknown','unverified_target'],true);
            $recommendations[]=['key'=>'goal:'.$g['id'],'priority'=>$unknown?1:($g['assessment']==='past_due'?0:2),
                'reason'=>$unknown?'The available data cannot establish target attainment.':($g['assessment']==='past_due'?'Target gap observed after the deadline.':'Target gap observed before or on the deadline.'),
                'title'=>($unknown?'Verify goal measurement: ':'Review target gap: ').$g['title'],
                'method'=>BusinessGoals::METRICS[$g['metric']]['method'],
                'action'=>$unknown?'Verify source coverage before making a decision.':'Review blockers and compare assumptions in the impact simulator before selecting an action.',
                'count'=>null,'records'=>[],'goals'=>[$g],'url'=>route('goals.show',$g['id']),'finding_key'=>null];
        }
        $scope=$this->entities->scope($user);
        $entityCount=(clone $scope)->count();
        $page=max(1,min(20,$page));
        $entities=$scope->orderBy('id')->forPage($page,10)->get(['id','name']);
        foreach($entities as $entity){
            $conflicts=$this->conflicts->scan($user,(int)$entity->id);
            foreach(collect($conflicts['findings'])->groupBy('category') as $category=>$findings){
                $priority=$category==='conflict'?0:($category==='coverage'?1:3);
                $recommendations[]=['key'=>'entity:'.$entity->id.':'.$category,'priority'=>$priority,
                    'reason'=>match($category){'conflict'=>'Explicitly comparable linked records disagree.','coverage'=>'Linked source coverage is incomplete.',default=>'Relationship needs human verification.'},
                    'title'=>$entity->name.' — '.str_replace('_',' ',$category).' review',
                    'method'=>'Grouped results from the entity conflict detector. Open the source analysis for individual rules and records.',
                    'action'=>'Review the mapped source records and confirmed comparison assumptions before correcting anything.',
                    'count'=>$findings->count(),'records'=>$findings->take(5)->map(fn($f)=>['label'=>$f['title'],'reference'=>$f['key'],'detail'=>$f['method'],'url'=>route('conflicts.show',$entity->id)])->values()->all(),
                    'goals'=>[],'url'=>route('conflicts.show',$entity->id),'finding_key'=>null];
            }
        }
        $history=$this->learning->summarize($user)['groups'];
        foreach($recommendations as &$item){
            $item['history']=$item['finding_key']!==null?($history[$item['finding_key']]??null):null;
        }
        unset($item);
        usort($recommendations,fn($a,$b)=>[$a['priority'],$a['key']]<=>[$b['priority'],$b['key']]);
        return ['generated_at'=>$scan['generated_at'],'items'=>$recommendations,'entity_count'=>$entityCount,'entity_page'=>$page,'entities_scanned'=>$entities->count(),'goal_count'=>$goals->count(),'goals'=>$assessments,'history'=>$history];
    }
}
