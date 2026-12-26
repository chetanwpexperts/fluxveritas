<?php
namespace App\Http\Controllers;
use App\Models\McpConnection;
use App\Models\McpRun;
use App\FluxMcp\ExecutionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class McpExecutionController extends Controller {
    private function org(Request $request): int{
        abort_unless($request->user()->role==='owner',403);
        return (int)$request->user()->organization_id;
    }
    public function index(Request $request,ExecutionService $service){
        $org=$this->org($request);
        $connections=McpConnection::where('organization_id',$org)->orderBy('id')->simplePaginate(25,['*'],'connections_page')->withQueryString();
        $runs=$service->scoped($org)->orderByDesc('id')->simplePaginate(20,['*'],'runs_page')->withQueryString();
        $enabled=$service->enabled();
        $endpoints=McpConnection::where('organization_id',$org)->whereIn('id',$runs->getCollection()->pluck('mcp_connection_id')->unique())->pluck('endpoint','id');
        $paceWarning=app(\App\Portal\ApprovalPace::class)->warning($request->user());
        return view('portal.mcp-execution',compact('connections','runs','enabled','endpoints','paceWarning'));
    }
    public function permissions(Request $request,int $id,ExecutionService $service){
        $org=$this->org($request);abort_unless($service->enabled(),403);
        $data=$request->validate(['tools'=>['sometimes','array','max:100'],'tools.*'=>['string','max:128','distinct'],
            'risk'=>['sometimes','array','max:100'],'risk.*'=>['string','in:'.implode(',',\App\FluxMcp\RiskPolicy::LEVELS)],
            'auto_run_low'=>['sometimes','boolean']]);
        DB::transaction(function()use($org,$id,$data){
            $connection=McpConnection::where('organization_id',$org)->lockForUpdate()->findOrFail($id);
            $tools=$data['tools']??[];
            $known=array_values($connection->tools['names']??[]);
            abort_unless(count(array_diff($tools,$known))===0,422);
            $risks=[];
            // Keyed by the tool's position in the discovered list, so tool names never pass through input keys.
            foreach(($data['risk']??[]) as $index=>$level){
                abort_unless(is_int($index)&&isset($known[$index]),422);
                if($level!==\App\FluxMcp\RiskPolicy::DEFAULT){$risks[$known[$index]]=$level;}
            }
            $connection->update(['allowed_tools'=>array_values($tools),'tool_risks'=>$risks?:null,'auto_run_low'=>(bool)($data['auto_run_low']??false)]);
            McpRun::where('mcp_connection_id',$id)->where('status','awaiting_approval')->update(['status'=>'cancelled','finished_at'=>now()]);
        });
        return back()->with('status','Permissions and risk levels updated. Pending requests cancelled.');
    }
    public function requestRun(Request $request,int $id,ExecutionService $service){
        $this->org($request);
        $data=$request->validate(['tool'=>['required','string','max:128'],'arguments'=>['required','string','max:8192']]);
        $run=$service->request($request->user(),$id,$data['tool'],$data['arguments']);
        return back()->with('status',$run->auto_approved
            ?'Low-risk request ran without a second approval. Result: '.str_replace('_',' ',$run->status).'.'
            :'Request recorded. Review and approve it below to execute.');
    }
    public function decide(Request $request,int $id,ExecutionService $service){
        $this->org($request);
        $data=$request->validate(['approve'=>['required','boolean'],'acknowledge'=>['sometimes','boolean']]);
        $service->decide($request->user(),$id,(bool)$data['approve'],(bool)($data['acknowledge']??false));
        return back()->with('status','Decision processed. Check execution history before any new request.');
    }
    public function clear(Request $request,int $id,ExecutionService $service){
        $run=$service->scoped($this->org($request))->findOrFail($id);
        abort_if(in_array($run->status,['running','awaiting_approval'],true),409);
        $run->update(['arguments'=>'{}','result'=>null]);
        return back()->with('status','Stored arguments and result cleared.');
    }
}
