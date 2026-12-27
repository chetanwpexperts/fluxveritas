<?php
namespace App\FluxIntelligence;
use App\Models\BusinessRule;
use App\Models\BusinessAlert;
use App\Modules\Events\Contracts\BusinessEvent;
use App\Modules\Events\Contracts\BusinessEventRecorder;
use Illuminate\Support\Facades\DB;
final class RuleEngine {
    public function __construct(private EventFeed $feed, private BusinessEventRecorder $events){}
    public function evaluate(int $organizationId,int $ruleId,bool $scheduled=false): bool {
        return DB::transaction(function() use($organizationId,$ruleId,$scheduled){
            $rule=BusinessRule::where('organization_id',$organizationId)->lockForUpdate()->findOrFail($ruleId);
            $end=now()->utc();
            if(!$rule->enabled||($scheduled&&(!$rule->next_evaluation_at||$rule->next_evaluation_at->gt($end)))){return false;}
            $start=$end->copy()->subHours($rule->window_hours);
            if($rule->condition==='sync_failed'){
                $count=DB::table('sync_runs as r')->join('tool_connections as c','c.id','=','r.tool_connection_id')
                    ->where('c.organization_id',$organizationId)->where('r.status','failed')
                    ->whereBetween('r.finished_at',[$start,$end])->count();
            } else {
                $query=$this->feed->query($organizationId)->whereBetween('occurred_at',[$start,$end]);
                if($rule->source_type){$query->where('source_type',$rule->source_type);}
                if($rule->event_kind){$query->where('kind',$rule->event_kind);}
                $count=$query->count();
            }
            $matched=match($rule->condition){
                'event_at_least','sync_failed'=>$count >= $rule->threshold,
                'event_below'=>$count < $rule->threshold,
                default=>throw new \InvalidArgumentException('Unknown rule condition.'),
            };
            // One alert per transition into a matched condition, not one per scheduler tick.
            $created=$matched&&!$rule->last_matched;
            if($created){
                $alert=BusinessAlert::create(['business_rule_id'=>$rule->id,'observed_count'=>$count,'window_start'=>$start,'window_end'=>$end]);
                app(\App\FluxAutomation\WorkflowEngine::class)->trigger($rule,$alert);
                $this->events->record(new BusinessEvent($organizationId,BusinessEvent::RULE_ALERT_CREATED,(int)$alert->id,\DateTimeImmutable::createFromInterface($end)));
            }
            $rule->update(['last_matched'=>$matched,'last_evaluated_at'=>$end,'next_evaluation_at'=>$end->copy()->addMinutes(15)]);
            return $created;
        });
    }
    public function tick(): int {
        $rules=BusinessRule::where('enabled',true)->where('next_evaluation_at','<=',now())
            ->whereIn('organization_id',\Illuminate\Support\Facades\DB::table('organizations')->whereNull('suspended_at')->select('id'))
            ->orderBy('next_evaluation_at')->orderBy('id')->limit(100)->get(['id','organization_id']);
        $created=0;
        foreach($rules as $rule){
            try{$created+=(int)$this->evaluate($rule->organization_id,$rule->id,true);}
            catch(\Illuminate\Database\Eloquent\ModelNotFoundException){continue;}
        }
        return $created;
    }
}
