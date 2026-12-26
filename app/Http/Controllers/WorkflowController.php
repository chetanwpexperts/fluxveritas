<?php
namespace App\Http\Controllers;
use App\Models\BusinessRule;
use App\Models\Workflow;
use App\FluxAutomation\WorkflowEngine;
use App\FluxAutomation\ActionRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class WorkflowController extends Controller {
    private function org(Request $request): int {
        abort_unless($request->user()->role==='owner',403);
        return (int)$request->user()->organization_id;
    }
    public function index(Request $request,WorkflowEngine $engine){
        $org=$this->org($request);
        $rules=BusinessRule::where('organization_id',$org)->orderBy('name')->get(['id','name']);
        $workflows=Workflow::whereIn('business_rule_id',$rules->pluck('id'))->orderByDesc('id')->simplePaginate(25,['*'],'workflows_page')->withQueryString();
        $runs=$engine->scoped($org)->orderByDesc('id')->simplePaginate(25,['*'],'runs_page')->withQueryString();
        $items=DB::table('workflow_review_items')->whereIn('workflow_run_id',$engine->scoped($org)->select('id'))->orderByDesc('id')->simplePaginate(25,['*'],'items_page')->withQueryString();
        $runIds=$runs->getCollection()->pluck('id')->merge($items->getCollection()->pluck('workflow_run_id'))->unique()->values();
        $runLabels=$runIds->isEmpty()?collect():DB::table('workflow_runs as r')->join('workflows as w','w.id','=','r.workflow_id')
            ->leftJoin('business_alerts as a','a.id','=','r.business_alert_id')->leftJoin('business_rules as br',function($join)use($org){$join->on('br.id','=','a.business_rule_id')->where('br.organization_id','=',$org);})
            ->whereIn('r.id',$runIds)->select('r.id','w.name as workflow_name','w.action','br.name as rule_name','br.condition','br.threshold','br.window_hours','a.observed_count','a.created_at as alert_at')->get()->keyBy('id');
        $paceWarning=app(\App\Portal\ApprovalPace::class)->warning($request->user());
        return view('portal.workflows',compact('rules','workflows','runs','items','runLabels','paceWarning'));
    }
    public function create(Request $request){
        $org=$this->org($request);
        $data=$request->validate(['business_rule_id'=>['required','integer'],'name'=>['required','string','max:120'],
            'action'=>['required','in:'.implode(',',array_keys(ActionRegistry::ACTIONS))],'requires_approval'=>['required','boolean']]);
        $workflow=DB::transaction(function() use($org,$data){
            $rule=BusinessRule::where('organization_id',$org)->lockForUpdate()->findOrFail($data['business_rule_id']);
            abort_if(Workflow::where('business_rule_id',$rule->id)->count()>=10,422,'Maximum 10 workflows per rule.');
            return Workflow::create($data);
        });
        if($request->boolean('visual_builder')){return redirect()->route('workflows.diagram',$workflow->id)->with('status','Workflow saved. Future alerts will trigger it.');}
        return back()->with('status','Workflow saved. Future alerts will trigger it.');
    }
    public function decide(Request $request,int $id,WorkflowEngine $engine){
        $this->org($request);
        $data=$request->validate(['approve'=>['required','boolean']]);
        $engine->decide($request->user(),$id,(bool)$data['approve']);
        return back()->with('status','Decision recorded.');
    }
    public function disable(Request $request,int $id){
        $org=$this->org($request);
        DB::transaction(function() use($org,$id){
            $workflow=Workflow::whereIn('business_rule_id',BusinessRule::where('organization_id',$org)->select('id'))->findOrFail($id);
            $workflow->update(['enabled'=>false]);
            \App\Models\WorkflowRun::where('workflow_id',$id)->whereIn('status',['queued','awaiting_approval'])->update(['status'=>'cancelled','finished_at'=>now()]);
        });
        return back()->with('status','Workflow disabled; pending runs cancelled.');
    }
    public function complete(Request $request,int $id,WorkflowEngine $engine){
        $org=$this->org($request);
        $item=DB::table('workflow_review_items')->where('id',$id)->whereIn('workflow_run_id',$engine->scoped($org)->select('id'))->first();
        abort_unless($item,404);
        DB::table('workflow_review_items')->where('id',$id)->whereNull('completed_at')->update(['completed_at'=>now(),'updated_at'=>now()]);
        return back()->with('status','Review item completed.');
    }
}
