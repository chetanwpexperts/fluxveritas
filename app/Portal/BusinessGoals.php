<?php
namespace App\Portal;
use App\Models\BusinessGoal;
use App\Models\BusinessGoalObservation;
use App\Models\Organization;
use App\Models\User;
use App\Modules\Goals\Contracts\GoalMeasurementReader;
use Illuminate\Support\Facades\DB;
final class BusinessGoals {
    public const METRICS=[
        'overdue_tasks'=>['label'=>'Overdue open tasks','direction'=>'at_most','method'=>'Open tasks due before today UTC in active workspace projects.'],
        'completed_tasks'=>['label'=>'Completed tasks in active projects','direction'=>'at_least','method'=>'Tasks currently marked completed in active workspace projects; not a cumulative delivery measure.'],
        'failed_syncs'=>['label'=>'Connections with latest failed run','direction'=>'at_most','method'=>'Count of polling connections whose highest-ID retained sync run failed.'],
        'pending_approvals'=>['label'=>'Pending workflow approvals','direction'=>'at_most','method'=>'Internal workflow runs currently awaiting owner approval.'],
        'observed_events'=>['label'=>'Observed events in last 7 complete UTC days','direction'=>'at_least','method'=>'Stored polling and webhook events during seven complete UTC days, excluding today. Not a productivity measure.'],
    ];
    public function __construct(private GoalMeasurementReader $reader){}
    public function scope(User $user){
        abort_unless($user->is_active&&$user->organization_id&&$user->role==='owner',403);
        return BusinessGoal::where('organization_id',$user->organization_id);
    }
    public function measure(User $user,string $metric): array {
        $this->scope($user);
        abort_unless(isset(self::METRICS[$metric]),422);
        $org=(int)$user->organization_id;
        $now=now()->utc();
        return $this->reader->measure($org,$metric,\DateTimeImmutable::createFromInterface($now))+['captured_at'=>$now];
    }
    /** Human-readable label for a stored assessment value (display only). */
    public static function assessmentLabel(?string $assessment): string {
        return match($assessment){
            'target_met'=>'target met','below_target'=>'not met yet','past_due'=>'past due',
            'unverified_target'=>'target met (unverified coverage)','unknown',null=>'unknown',
            default=>str_replace('_',' ',$assessment),
        };
    }
    public function assess(BusinessGoal $goal,array $measurement): string {
        if($measurement['observed_value']===null){return 'unknown';}
        $met=$goal->direction==='at_most'?$measurement['observed_value']<=$goal->target:$measurement['observed_value']>=$goal->target;
        if($met&&$measurement['coverage']!=='observed_records'){return 'unverified_target';}
        if($met){return 'target_met';}
        return $measurement['captured_at']->toDateString()>$goal->due_date->toDateString()?'past_due':'below_target';
    }
    private function record(User $user,BusinessGoal $goal,array $measurement): BusinessGoalObservation {
        return BusinessGoalObservation::create($measurement+['business_goal_id'=>$goal->id,'recorded_by'=>$user->id,'assessment'=>$this->assess($goal,$measurement)]);
    }
    public function create(User $user,array $data): BusinessGoal {
        $scope=$this->scope($user);
        $measurement=$this->measure($user,$data['metric']);
        return DB::transaction(function()use($user,$scope,$data,$measurement){
            Organization::whereKey($user->organization_id)->lockForUpdate()->firstOrFail();
            abort_if($scope->count()>=100,422,'Maximum 100 goals per workspace.');
            $goal=BusinessGoal::create([
                'organization_id'=>$user->organization_id,'created_by'=>$user->id,'title'=>$data['title'],
                'metric'=>$data['metric'],'direction'=>self::METRICS[$data['metric']]['direction'],
                'target'=>$data['target'],'due_date'=>$data['due_date'],'status'=>'active',
            ]);
            $this->record($user,$goal,$measurement);
            return $goal;
        });
    }
    public function observe(User $user,int $id): void {
        $goal=$this->scope($user)->findOrFail($id);
        abort_unless($goal->status==='active',409);
        $measurement=$this->measure($user,$goal->metric);
        DB::transaction(function()use($user,$id,$measurement){
            $goal=$this->scope($user)->lockForUpdate()->findOrFail($id);
            abort_unless($goal->status==='active',409);
            abort_if(BusinessGoalObservation::where('business_goal_id',$id)->count()>=1000,422,'Maximum 1000 observations per goal.');
            $last=BusinessGoalObservation::where('business_goal_id',$id)->orderByDesc('id')->first();
            abort_if($last&&$last->captured_at->gt(now()->subMinute()),429,'Wait one minute between observations.');
            $this->record($user,$goal,$measurement);
        });
    }
    public function archive(User $user,int $id): void {
        DB::transaction(function()use($user,$id){
            $goal=$this->scope($user)->lockForUpdate()->findOrFail($id);
            $goal->update(['status'=>'archived']);
        });
    }
}
