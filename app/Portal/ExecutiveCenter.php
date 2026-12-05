<?php
namespace App\Portal;
use App\Models\User;
final class ExecutiveCenter {
    public function __construct(private BusinessRisk $risk,private CommandCenter $operations,private BusinessMemory $memory){}
    public function snapshot(User $user,int $page=1): array {
        $journal=$this->memory->scope($user);
        $risk=$this->risk->analyze($user,$page);
        $operations=$this->operations->snapshot($user,7);
        $goals=$risk['analysis']['goals'];
        $statuses=['target_met'=>0,'past_due'=>0,'below_target'=>0,'unknown'=>0,'unverified_target'=>0];
        foreach($goals as $goal){$statuses[$goal['assessment']]++;}
        $outcomes=['achieved'=>0,'partial'=>0,'not_achieved'=>0,'unknown'=>0];
        foreach($risk['analysis']['history'] as $group){
            foreach($outcomes as $key=>$value){$outcomes[$key]+=$group[$key];}
        }
        $open=(clone $journal)->where('status','open');
        $due=(clone $open)->whereNotNull('review_due_date')->whereDate('review_due_date','<=',now()->utc()->toDateString());
        $anomalies=array_values(array_filter($risk['signals'],fn($signal)=>$signal['status']==='adverse_anomaly'));
        usort($anomalies,fn($a,$b)=>($b['score']['adverse_score']<=>$a['score']['adverse_score'])?:($a['id']<=>$b['id']));
        return [
            'generated_at'=>now()->utc()->toIso8601String(),'risk'=>$risk,'operations'=>$operations,
            'goal_statuses'=>$statuses,'goals'=>array_values($goals),'outcomes'=>$outcomes,
            'open_decisions'=>$open->count(),'reviews_due'=>$due->count(),
            'due_decisions'=>$due->orderBy('review_due_date')->orderBy('id')->limit(8)->get(['id','title','review_due_date']),
            'anomalies'=>$anomalies,
            'modeled_goals'=>count(array_filter($risk['signals'],fn($s)=>$s['model']!==null)),
        ];
    }
}
