<?php
namespace App\Http\Controllers;
use App\FluxAutomation\TemplateCatalog;
use Illuminate\Http\Request;
final class AutomationTemplateController extends Controller {
    private function org(Request $request): int {
        abort_unless($request->user()->role==='owner',403);
        return (int)$request->user()->organization_id;
    }
    public function index(Request $request){
        $this->org($request);
        return view('portal.automation-templates',['templates'=>TemplateCatalog::TEMPLATES]);
    }
    public function show(Request $request,string $key,TemplateCatalog $catalog){
        $this->org($request);
        return view('portal.automation-template', ['key'=>$key,'template'=>$catalog->get($key)]);
    }
    public function install(Request $request,string $key,TemplateCatalog $catalog){
        $org=$this->org($request);
        $catalog->get($key);
        $data=$request->validate(['name'=>['required','string','max:120'],'window_hours'=>['required','integer','min:1','max:168'],
            'threshold'=>['required','integer','min:1','max:100000'],'confirm'=>['accepted']]);
        $workflow=$catalog->install($org,$key,$data);
        return redirect()->route('workflows.diagram',$workflow->id)->with('status','Template installed. The next rule evaluation may create an alert; owner approval is required before the review item is created.');
    }
}
