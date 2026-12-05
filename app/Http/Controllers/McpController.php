<?php
namespace App\Http\Controllers;
use App\FluxMcp\DiscoveryClient;
use App\FluxMcp\EndpointPolicy;
use App\Models\McpConnection;
use Illuminate\Http\Request;
use App\Portal\ResourceLimits;
use Illuminate\Support\Facades\DB;
final class McpController extends Controller {
    private function org(Request $request): int {
        abort_unless($request->user()->role==='owner',403);
        return (int)$request->user()->organization_id;
    }
    public function index(Request $request){
        $connections=McpConnection::where('organization_id',$this->org($request))->orderByDesc('id')->simplePaginate(25);
        return view('portal.mcp',compact('connections'));
    }
    public function save(Request $request,EndpointPolicy $policy){
        $org=$this->org($request);
        $data=$request->validate(['endpoint'=>['required','string','max:200'],'credential'=>['required','string','max:4096']]);
        try{$policy->host($data['endpoint']);}catch(\InvalidArgumentException){return back()->withErrors(['endpoint'=>'MCP endpoint is not approved.']);}
        DB::transaction(function()use($org,$data){
            ResourceLimits::lock($org);
            $identity=['organization_id'=>$org,'endpoint'=>$data['endpoint']];
            ResourceLimits::connection('mcp_connections','mcp_connections',$identity);
            McpConnection::updateOrCreate($identity,['credential'=>$data['credential'],'tools'=>null,'discovered_at'=>null,'allowed_tools'=>null]);
        });
        return back()->with('status','Connection saved. Discover tools to verify access.');
    }
    public function discover(Request $request,int $id,DiscoveryClient $client){
        $org=$this->org($request);
        $connection=McpConnection::where('organization_id',$org)->findOrFail($id);
        try{
            $tools=$client->discover($connection);
            DB::transaction(function()use($org,$id,$connection,$tools){
                $current=McpConnection::where('organization_id',$org)->lockForUpdate()->findOrFail($id);
                if($current->getRawOriginal('credential')!==$connection->getRawOriginal('credential')){throw new \RuntimeException('Connection changed.');}
                $current->update(['tools'=>$tools,'discovered_at'=>now(),'allowed_tools'=>null]);
            });
        }catch(\Throwable){return back()->with('status','Discovery failed. Check server compatibility and credentials.');}
        return back()->with('status','Tool discovery completed. No tools executed.');
    }
    public function remove(Request $request,int $id){
        McpConnection::where('organization_id',$this->org($request))->findOrFail($id)->delete();
        return back()->with('status','MCP connection deleted.');
    }
}
