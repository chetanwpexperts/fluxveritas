<?php
namespace App\Portal;
use App\Models\User;
use App\Models\BusinessGoalObservation;
final class BusinessRisk {
    public function __construct(private BusinessGoals $goals,private DecisionEngine $decisions,private RobustAnomalyModel $model){}
    public function analyze(User $user,int $page=1): array {
        $goals=$this->goals->scope($user)->where('status','active')->orderBy('id')->limit(100)->get();
        $analysis=$this->decisions->analyze($user,$page);
        $measurements=[];$signals=[];
        $today=now()->utc()->startOfDay();
        foreach($goals as $goal){
            $measurement=$measurements[$goal->metric]??=$this->goals->measure($user,$goal->metric);
            $status='insufficient_history';$fit=null;$score=null;
            // Only one latest recorded observation per distinct completed UTC day.
            // Exclude current day, null counts, and any day whose latest sample has partial coverage.
            $rows=BusinessGoalObservation::where('business_goal_id',$goal->id)
                ->where('captured_at','>=',$today->copy()->subDays(60))
                ->where('captured_at','<',$today)->orderByDesc('captured_at')->orderByDesc('id')
                ->limit(1000)->get(['id','captured_at','observed_value','coverage']);
            $daily=[];
            foreach($rows as $row){
                $day=$row->captured_at->copy()->utc()->toDateString();
                if(!array_key_exists($day,$daily)){$daily[$day]=$row;}
            }
            $values=[];
            foreach($daily as $row){
                if($row->coverage==='observed_records'&&$row->observed_value!==null){$values[]=$row->observed_value;}
            }
            if($measurement['coverage']!=='observed_records'||$measurement['observed_value']===null){
                $status='unknown_coverage';
            }else{
                $fit=$this->model->fit($values);
                if($fit!==null){
                    $score=$this->model->score($fit,$measurement['observed_value'],$goal->direction);
                    $status=$score['flagged']?'adverse_anomaly':'no_adverse_anomaly';
                }
            }
            $signals[]=['id'=>$goal->id,'title'=>$goal->title,'metric'=>$goal->metric,'direction'=>$goal->direction,
                'observed'=>$measurement['observed_value'],'coverage'=>$measurement['coverage'],'status'=>$status,
                'samples'=>count($values),'model'=>$fit,'score'=>$score];
        }
        $counts=[0,0,0,0];
        foreach($analysis['items'] as $item){$counts[$item['priority']]++;}
        return ['analysis'=>$analysis,'signals'=>$signals,'counts'=>$counts,
            'anomalies'=>count(array_filter($signals,fn($s)=>$s['status']==='adverse_anomaly')),
            'generated_at'=>now()->utc()->toIso8601String()];
    }
}
