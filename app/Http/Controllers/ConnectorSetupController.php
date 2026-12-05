<?php
namespace App\Http\Controllers;
use App\Models\ToolConnection;
use App\Models\SyncRun;
use Illuminate\Http\Request;
final class ConnectorSetupController extends Controller {
    private function org(Request $request): int {
        abort_unless($request->user()->role==='owner',403);
        return (int)$request->user()->organization_id;
    }
    public function setup(Request $request,string $driver){
        $this->org($request);
        abort_unless(in_array($driver,['github','gitlab','rest'],true),404);
        $restricted=$driver==='rest'&&empty(config('fluxconnect.rest_hosts'));
        return view('portal.connector-setup',compact('driver','restricted'));
    }
    public function show(Request $request,int $id){
        $connection=ToolConnection::where('organization_id',$this->org($request))->findOrFail($id,['id','driver','resource','last_synced_at','auto_sync']);
        $runs=SyncRun::where('tool_connection_id',$id)->orderByDesc('id')->simplePaginate(20);
        return view('portal.connector-detail',compact('connection','runs'));
    }
}
