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
        return view('portal.mcp-execution',compact('connections','runs','enabled'));
    }
    public function permissions(Request $request,int $id,ExecutionService $service){
        $org=$this->org($request);abort_unless($service->enabled(),403);
        $data=$request->validate(['tools'=>['sometimes','array','max:100'],'tools.*'=>['string','max:128','distinct']]);
        DB::transaction(function()use($org,$id,$data){
            $connection=McpConnection::where('organization_id',$org)->lockForUpdate()->findOrFail($id);
            $tools=$data['tools']??[];
            abort_unless(count(array_diff($tools,$connection->tools['names']??[]))===0,422);
            $connection->update(['allowed_tools'=>array_values($tools)]);
            McpRun::where('mcp_connection_id',$id)->where('status','awaiting_approval')->update(['status'=>'cancelled','finished_at'=>now()]);
        });
        return back()->with('status','Permissions updated. Pending requests cancelled.');
    }
    public function requestRun(Request $request,int $id,ExecutionService $service){
        $this->org($request);
        $data=$request->validate(['tool'=>['required','string','max:128'],'arguments'=>['required','string','max:8192']]);
        $service->request($request->user(),$id,$data['tool'],$data['arguments']);
        return back()->with('status','Request recorded. Review and approve separately to execute.');
    }
    public function decide(Request $request,int $id,ExecutionService $service){
        $this->org($request);
        $data=$request->validate(['approve'=>['required','boolean']]);
        $service->decide($request->user(),$id,(bool)$data['approve']);
        return back()->with('status','Decision processed. Check execution history before any new request.');
    }
    public function clear(Request $request,int $id,ExecutionService $service){
        $run=$service->scoped($this->org($request))->findOrFail($id);
        abort_if(in_array($run->status,['running','awaiting_approval'],true),409);
        $run->update(['arguments'=>'{}','result'=>null]);
        return back()->with('status','Stored arguments and result cleared.');
    }
}
