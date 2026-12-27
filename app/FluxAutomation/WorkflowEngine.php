<?php
namespace App\FluxAutomation;
use App\Models\BusinessRule;
use App\Models\BusinessAlert;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class WorkflowEngine {
    public function __construct(private ActionRegistry $actions,private \App\Portal\AutomationPause $pause,private \App\Portal\ApprovalNotices $notices){}
    // Called inside the rule transaction, so alert and workflow trigger commit together.
    public function trigger(BusinessRule $rule,BusinessAlert $alert): void {
        if ($alert->business_rule_id!=$rule->id) { throw new \InvalidArgumentException('Alert mismatch.'); }
        foreach(Workflow::where('business_rule_id',$rule->id)->where('enabled',true)->get() as $workflow){
            $run=WorkflowRun::firstOrCreate(['workflow_id'=>$workflow->id,'business_alert_id'=>$alert->id],
                ['status'=>$workflow->requires_approval?'awaiting_approval':'queued']);
            if($run->wasRecentlyCreated&&$run->status==='awaiting_approval'){
                $this->notices->record((int)$rule->organization_id,'workflow',(int)$run->id,'Automation “'.$workflow->name.'”, triggered by the rule “'.$rule->name.'”');
            }
        }
    }
    public function scoped(int $org) {
        return WorkflowRun::whereIn('workflow_id',Workflow::whereIn('business_rule_id',BusinessRule::where('organization_id',$org)->select('id'))->select('id'));
    }
    public function decide(User $user,int $id,bool $approve): void {
        abort_unless($user->is_active && $user->role==='owner' && $user->organization_id,403);
        // Rejecting stays possible while paused; approving waits for resume.
        if($approve){$this->pause->assertRunning((int)$user->organization_id);}
        DB::transaction(function() use($user,$id,$approve){
            $run=$this->scoped((int)$user->organization_id)->lockForUpdate()->findOrFail($id);
            abort_unless($run->status==='awaiting_approval',409);
            $workflow=Workflow::findOrFail($run->workflow_id);
            abort_unless($workflow->enabled,409);
            $run->update($approve?['status'=>'queued','approved_by'=>$user->id,'approved_at'=>now()]:
                ['status'=>'rejected','finished_at'=>now()]);
        });
    }
    public function execute(int $id): bool {
        try {
            return DB::transaction(function() use($id){
                $run=WorkflowRun::whereKey($id)->lockForUpdate()->first();
                if(!$run||$run->status!=='queued'){return false;}
                $workflow=Workflow::findOrFail($run->workflow_id);
                $alert=BusinessAlert::findOrFail($run->business_alert_id);
                $rule=BusinessRule::findOrFail($workflow->business_rule_id);
                // Paused workspace: leave the run queued so it runs after resume.
                if($this->pause->paused((int)$rule->organization_id)){return false;}
                if(!$workflow->enabled||$alert->business_rule_id!=$workflow->business_rule_id){
                    $run->update(['status'=>'cancelled','finished_at'=>now()]);return false;
                }
                if($workflow->requires_approval&&(!$run->approved_by||!$run->approved_at)){
                    $run->update(['status'=>'awaiting_approval']);return false;
                }
                $this->actions->execute($workflow->action,$run);
                $run->update(['status'=>'succeeded','finished_at'=>now()]);
                return true;
            });
        } catch (\Throwable) {
            WorkflowRun::whereKey($id)->where('status','queued')->update(['status'=>'failed','error_code'=>'action_failed','finished_at'=>now()]);
            return false;
        }
    }
    public function tick(): int {
        $count=0;
        // Paused workspaces are skipped here, so their waiting runs never crowd out other workspaces.
        $active=BusinessRule::query()->select('business_rules.id')->join('organizations as o','o.id','=','business_rules.organization_id')->whereNull('o.automation_paused_at')->whereNull('o.suspended_at');
        $workflows=Workflow::whereIn('business_rule_id',$active)->select('id');
        foreach(WorkflowRun::where('status','queued')->whereIn('workflow_id',$workflows)->orderBy('id')->limit(100)->pluck('id') as $id){
            $count+=(int)$this->execute($id);
        }
        return $count;
    }
}
