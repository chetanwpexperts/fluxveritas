<?php
namespace App\Portal;
use App\Models\User;
final class ImpactSimulator {
    public function __construct(private BusinessGoals $goals){}
    public function baseline(User $user,int $id): array {
        $goal=$this->goals->scope($user)->findOrFail($id);
        abort_unless($goal->status==='active',409,'Archived goals cannot be simulated.');
        $measurement=$this->goals->measure($user,$goal->metric);
        return ['goal'=>$goal,'measurement'=>$measurement,'metric'=>BusinessGoals::METRICS[$goal->metric]];
    }
    public function compare(User $user,int $id,array $scenarios): array {
        $base=$this->baseline($user,$id);
        $goal=$base['goal'];$value=$base['measurement']['observed_value'];
        $results=[];
        foreach($scenarios as $scenario){
            $cases=[];
            foreach(['low','expected','high'] as $case){
                $delta=(int)$scenario[$case];
                // Improvement is positive for either goal direction; deterioration is negative.
                $raw=$value===null?null:$value+($goal->direction==='at_most'?-$delta:$delta);
                $projected=$raw===null?null:max(0,$raw);
                $gap=$projected===null?null:($goal->direction==='at_most'?max(0,$projected-$goal->target):max(0,$goal->target-$projected));
                $cases[$case]=['improvement'=>$delta,'projected'=>$projected,'gap'=>$gap,'clamped'=>$raw!==null&&$raw<0];
            }
            $cost=(int)$scenario['cost_minor'];$benefit=(int)$scenario['benefit_minor'];
            $results[]=['name'=>$scenario['name'],'cases'=>$cases,'cost_minor'=>$cost,'benefit_minor'=>$benefit,
                'net_minor'=>$benefit-$cost,'hours'=>(int)$scenario['hours']];
        }
        return $base+['results'=>$results];
    }
}
