<?php
namespace App\Http\Controllers;
use App\Models\BusinessRule;
use App\Models\BusinessAlert;
use App\FluxIntelligence\RuleEngine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class BusinessRuleController extends Controller {
    private function org(Request $request): int {
        abort_unless($request->user()->role==='owner',403);
        return (int)$request->user()->organization_id;
    }
    public function index(Request $request){
        $org=$this->org($request);
        $rules=BusinessRule::where('organization_id',$org)->orderByDesc('id')->simplePaginate(25,['*'],'rules_page')->withQueryString();
        $alerts=DB::table('business_alerts as a')->join('business_rules as r','r.id','=','a.business_rule_id')->where('r.organization_id',$org)
            ->select('a.*','r.name as rule_name','r.condition','r.threshold')->orderByDesc('a.id')->simplePaginate(25,['*'],'alerts_page')->withQueryString();
        return view('portal.rules',compact('rules','alerts'));
    }
    public function create(Request $request){
        $org=$this->org($request);
        $data=$request->validate(['name'=>['required','string','max:120'],'condition'=>['required','in:event_at_least,event_below,sync_failed'],
            'source_type'=>['nullable','in:github,gitlab,rest,webhook'],'event_kind'=>['nullable','string','max:80','regex:/\\A[A-Za-z0-9_.:-]+\\z/'],
            'window_hours'=>['required','integer','min:1','max:168'],'threshold'=>['required','integer','min:1','max:100000']]);
        if($data['condition']==='sync_failed'){$data['source_type']=null;$data['event_kind']=null;}
        DB::transaction(function() use($org,$data){
            \App\Models\Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            abort_if(BusinessRule::where('organization_id',$org)->count()>=50,422,'Maximum 50 rules.');
            BusinessRule::create($data+['organization_id'=>$org,'next_evaluation_at'=>now(),'enabled'=>true]);
        });
        return back()->with('status','Rule created. Scheduled evaluation is enabled.');
    }
    public function evaluate(Request $request,int $id,RuleEngine $engine){
        $created=$engine->evaluate($this->org($request),$id);
        return back()->with('status',$created?'Alert created.':'No new alert (condition not newly matched, or rule disabled).');
    }
    public function toggle(Request $request,int $id){
        $rule=BusinessRule::where('organization_id',$this->org($request))->findOrFail($id);
        $enabled=$request->validate(['enabled'=>['required','boolean']])['enabled'];
        $rule->update(['enabled'=>(bool)$enabled,'next_evaluation_at'=>$enabled?now():null]);
        return back()->with('status','Rule updated.');
    }
    public function acknowledge(Request $request,int $id){
        $org=$this->org($request);
        $alert=BusinessAlert::whereIn('business_rule_id',BusinessRule::where('organization_id',$org)->select('id'))->findOrFail($id);
        BusinessAlert::whereKey($alert->id)->whereNull('acknowledged_at')->update(['acknowledged_at'=>now()]);
        return back()->with('status','Alert acknowledged.');
    }
    public function remove(Request $request,int $id){
        BusinessRule::where('organization_id',$this->org($request))->findOrFail($id)->delete();
        return back()->with('status','Rule and its alerts deleted.');
    }
}
