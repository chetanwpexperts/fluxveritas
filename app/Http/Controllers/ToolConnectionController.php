<?php
namespace App\Http\Controllers;
use App\Models\ToolConnection;
use App\Models\IntegrationEvent;
use App\FluxConnect\SyncDispatcher;
use App\Models\SyncRun;
use Illuminate\Http\Request;
use App\Portal\ResourceLimits;
use Illuminate\Support\Facades\DB;
final class ToolConnectionController extends Controller {
    private function org(Request $request): int {
        abort_unless($request->user()->role==='owner',403);
        return (int)$request->user()->organization_id;
    }
    public function index(Request $request) {
        $connections=ToolConnection::where('organization_id',$this->org($request))->orderBy('id')->simplePaginate(25,['id','driver','resource','last_synced_at','auto_sync']);
        $counts=IntegrationEvent::whereIn('tool_connection_id',$connections->getCollection()->pluck('id'))->selectRaw('tool_connection_id, count(*) as total')->groupBy('tool_connection_id')->pluck('total','tool_connection_id');
        $runs=SyncRun::whereIn('id',SyncRun::whereIn('tool_connection_id',$connections->getCollection()->pluck('id'))->selectRaw('max(id)')->groupBy('tool_connection_id'))->get()->keyBy('tool_connection_id');
        return view('portal.integrations',compact('connections','counts','runs'));
    }
    public function save(Request $request) {
        $org=$this->org($request);
        $driver=$request->input('driver','github');
        $request->merge(['driver'=>$driver]);
        $data=$request->validate(['driver'=>['required','in:github,gitlab'],'resource'=>['required','string','max:200'],'credential'=>['required','string','max:4096']]);
        $resource=$data['resource'];
        if ($driver==='github') {
            abort_unless(preg_match('~\\A[A-Za-z0-9_-]+/[A-Za-z0-9_.-]+\\z~D',$resource)&&!in_array(explode('/',$resource)[1],['.','..'],true),422);
            $resource=strtolower($resource);
        } else { abort_unless(preg_match('/\\A[1-9][0-9]{0,17}\\z/',$resource),422); }
        $connection=DB::transaction(function()use($org,$driver,$resource,$data){
            ResourceLimits::lock($org);
            $identity=['organization_id'=>$org,'driver'=>$driver,'resource'=>$resource];
            ResourceLimits::connection('tool_connections','connections',$identity);
            return ToolConnection::updateOrCreate($identity,['credential'=>$data['credential'],'last_synced_at'=>null,'auto_sync'=>false,'next_sync_at'=>null]);
        });
        if($request->boolean('guided')){return redirect()->route('tools.detail',$connection->id)->with('status','Connection saved. Queue a verification sync.');}
        return back()->with('status','Connection saved. Run a sync to verify access.');
    }
    public function sync(Request $request,int $id,SyncDispatcher $dispatcher) {
        $run=$dispatcher->enqueue($this->org($request),$id);
        abort_unless($run,429,'Daily workspace sync limit reached.');
        return back()->with('status','Sync run status: '.$run->status.'. Refresh this page to check progress.');
    }
    public function schedule(Request $request,int $id) {
        $data=$request->validate(['auto_sync'=>['required','boolean']]);
        $connection=ToolConnection::where('organization_id',$this->org($request))->findOrFail($id);
        $enabled=(bool)$data['auto_sync'];
        $connection->update(['auto_sync'=>$enabled,'next_sync_at'=>$enabled?now()->addHour():null]);
        return back()->with('status',$enabled?'Hourly synchronization enabled.':'Scheduled synchronization disabled.');
    }
    public function remove(Request $request,int $id) {
        ToolConnection::where('organization_id',$this->org($request))->findOrFail($id)->delete();
        return back()->with('status','Connection and imported events removed.');
    }
}
