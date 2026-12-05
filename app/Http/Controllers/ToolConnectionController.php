<?php
namespace App\Http\Controllers;
use App\Models\ToolConnection;
use App\Models\IntegrationEvent;
use App\FluxConnect\SyncEngine;
use Illuminate\Http\Request;
final class ToolConnectionController extends Controller {
    private function org(Request $request): int {
        abort_unless($request->user()->role==='owner',403);
        return (int)$request->user()->organization_id;
    }
    public function index(Request $request) {
        $connections=ToolConnection::where('organization_id',$this->org($request))->orderBy('id')->get();
        $counts=IntegrationEvent::whereIn('tool_connection_id',$connections->pluck('id'))->selectRaw('tool_connection_id, count(*) as total')->groupBy('tool_connection_id')->pluck('total','tool_connection_id');
        return view('portal.integrations',compact('connections','counts'));
    }
    public function save(Request $request) {
        $org=$this->org($request);
        $data=$request->validate(['resource'=>['required','string','max:200','regex:~\\A[A-Za-z0-9_-]+/[A-Za-z0-9_.-]+\\z~D'],'credential'=>['required','string','max:4096']]);
        abort_if(in_array(explode('/',$data['resource'])[1],['.','..'],true),422);
        ToolConnection::updateOrCreate(['organization_id'=>$org,'driver'=>'github','resource'=>strtolower($data['resource'])],['credential'=>$data['credential'],'last_synced_at'=>null]);
        return back()->with('status','Connection saved. Run a sync to verify access.');
    }
    public function sync(Request $request,int $id,SyncEngine $engine) {
        $org=$this->org($request);
        ToolConnection::where('organization_id',$org)->findOrFail($id);
        try { $count=$engine->sync($org,$id); }
        catch (\Exception) { return back()->with('status','Sync failed. Check repository permissions and connection settings.'); }
        return back()->with('status',"Processed {$count} recent commit records.");
    }
    public function remove(Request $request,int $id) {
        ToolConnection::where('organization_id',$this->org($request))->findOrFail($id)->delete();
        return back()->with('status','Connection and imported events removed.');
    }
}
