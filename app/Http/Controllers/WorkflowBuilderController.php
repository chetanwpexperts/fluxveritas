<?php
namespace App\Http\Controllers;
use App\Models\BusinessRule;
use App\Models\Workflow;
use Illuminate\Http\Request;
final class WorkflowBuilderController extends Controller {
    private function org(Request $request): int {
        abort_unless($request->user()->role==='owner',403);
        return (int)$request->user()->organization_id;
    }
    public function index(Request $request){
        $rules=BusinessRule::where('organization_id',$this->org($request))->orderBy('name')->get(['id','name','enabled','condition','threshold','window_hours']);
        return view('portal.workflow-builder',compact('rules'));
    }
    public function show(Request $request,int $id){
        $ruleIds=BusinessRule::where('organization_id',$this->org($request))->select('id');
        $workflow=Workflow::whereIn('business_rule_id',$ruleIds)->findOrFail($id);
        $rule=BusinessRule::findOrFail($workflow->business_rule_id);
        return view('portal.workflow-diagram',compact('workflow','rule'));
    }
}
