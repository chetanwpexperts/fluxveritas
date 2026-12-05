<?php
namespace App\Portal;
use App\Models\User;
use App\Models\BusinessDecision;
use App\Models\BusinessDecisionReview;
final class OutcomeLearning {
    private const KEYS=['overdue_tasks','sync_failures','unverified_connections','pending_approvals','activity_drop'];
    public function __construct(private BusinessMemory $memory){}
    public function summarize(User $user): array {
        $scope=$this->memory->scope($user);
        $decisions=$scope->where('status','reviewed')->orderByDesc('id')->limit(1000)->get(['id','finding_key','evidence_snapshot','captured_at']);
        $reviews=BusinessDecisionReview::whereIn('business_decision_id',$decisions->pluck('id'))->get(['business_decision_id','outcome','evidence_snapshot','captured_at'])->keyBy('business_decision_id');
        $groups=[];$total=0;
        foreach($decisions as $decision){
            $review=$reviews->get($decision->id);$key=$decision->finding_key;
            if(!$review||!in_array($key,self::KEYS,true)){continue;}
            $groups[$key]??=['reviewed'=>0,'achieved'=>0,'partial'=>0,'not_achieved'=>0,'unknown'=>0,'lower'=>0,'same'=>0,'higher'=>0,'not_comparable'=>0,'no_longer_matched'=>0,'examples'=>[]];
            $g=&$groups[$key];$g['reviewed']++;$total++;
            $outcome=in_array($review->outcome,['achieved','partial','not_achieved','unknown'],true)?$review->outcome:'unknown';
            $g[$outcome]++;
            $before=$decision->evidence_snapshot;$after=$review->evidence_snapshot;
            $a=$before['finding']??null;$b=$after['finding']??null;
            $comparison='not_comparable';
            if(($before['schema']??null)===1&&($after['schema']??null)===1&&($a['key']??null)===$key){
                if(array_key_exists('finding',$after)&&$after['finding']===null){
                    $g['no_longer_matched']++;
                }
                // Activity-drop counts represent moving windows, not a stable
                // target metric. Never treat their difference as improvement.
                if($key!=='activity_drop'&&($b['key']??null)===$key&&
                    ($a['source']??null)===($b['source']??null)&&
                    is_int($a['count']??null)&&is_int($b['count']??null)&&
                    $review->captured_at->gte($decision->captured_at)){
                    $comparison=$b['count']<$a['count']?'lower':($b['count']>$a['count']?'higher':'same');
                }
            }
            $g[$comparison]++;
            if(count($g['examples'])<5){
                $g['examples'][]=['id'=>$decision->id,'outcome'=>$outcome,'comparison'=>$comparison,'reviewed_at'=>$review->captured_at->toIso8601String()];
            }
            unset($g);
        }
        foreach($groups as &$g){
            $known=$g['reviewed']-$g['unknown'];
            $g['known_outcomes']=$known;
            $g['achieved_share']=$known?round(100*$g['achieved']/$known,1):null;
            $g['guidance']=$g['reviewed']<5||$known<5
                ?'Limited review history; collect more outcomes before drawing patterns.'
                :($g['not_achieved']+$g['partial']>$g['achieved']
                    ?'Past reviews frequently report incomplete outcomes. Revisit decision assumptions and inspect the original records.'
                    :'Review prior decisions for relevant context; reported outcomes do not establish that a particular action works.');
        }
        unset($g);
        ksort($groups);
        return ['groups'=>$groups,'reviewed'=>$total,'generated_at'=>now()->utc()->toIso8601String()];
    }
}
