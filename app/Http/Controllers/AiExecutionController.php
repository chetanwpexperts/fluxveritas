<?php
namespace App\Http\Controllers;
use App\FluxAI\AiExecution;
use App\Models\AiRun;
use App\Models\Organization;
use App\Models\IntegrationConnection;
use App\Integrations\ProviderCatalog;
use App\FluxIntelligence\EventFeed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class AiExecutionController extends Controller {
    private function org(Request $request): int{
        abort_unless($request->user()->role==='owner',403);
        return (int)$request->user()->organization_id;
    }
    public function index(Request $request,EventFeed $feed){
        $org=$this->org($request);
        $data=$request->validate(['days'=>['nullable','integer','in:7,30,90']]);
        $days=(int)($data['days']??30);
        $providers=IntegrationConnection::where('organization_id',$org)->where('enabled',true)->get();
        $runs=AiRun::where('organization_id',$org)->orderByDesc('id')->simplePaginate(10)->withQueryString();
        $limit=Organization::findOrFail($org)->ai_daily_limit;
        $used=AiRun::where('organization_id',$org)->where('created_at','>=',now()->utc()->startOfDay())->count();
        $summary=$feed->summary($org,$days);
        return view('portal.ai-execution',compact('providers','runs','limit','used','summary','days'));
    }
    public function generate(Request $request,AiExecution $execution){
        $this->org($request);
        $data=$request->validate(['provider'=>['required','in:'.implode(',',array_keys(ProviderCatalog::AI))],'days'=>['required','integer','in:7,30,90'],'consent'=>['accepted']]);
        $run=$execution->run($request->user(),$data['provider'],'summary',(int)$data['days'],true);
        return redirect()->route('ai.execution',['days'=>$data['days']])->with('status',$run->status==='succeeded'?'AI summary generated.':'AI request failed. The attempt counts toward your limit.');
    }
    public function limit(Request $request){
        $org=$this->org($request);
        $data=$request->validate(['daily_limit'=>['required','integer','min:0','max:50']]);
        DB::transaction(function()use($org,$data){
            $organization=Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            $organization->ai_daily_limit=$data['daily_limit'];$organization->save();
        });
        return back()->with('status','Daily limit saved.');
    }
    public function remove(Request $request,int $id){
        $run=AiRun::where('organization_id',$this->org($request))->findOrFail($id);
        // Retain metering records to prevent bypassing the daily limit.
        $run->update(['result'=>null]);
        return back()->with('status','Stored summary deleted; usage record retained.');
    }
}
