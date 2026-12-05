<?php
namespace App\Http\Controllers;
use App\Portal\PlanCatalog;
use App\Portal\ResourceLimits;
use App\Models\Organization;
use App\Models\MemberInvitation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class BillingController extends Controller {
    public function index(Request $request){
        abort_unless($request->user()->role==='owner',403);
        $org=(int)$request->user()->organization_id;
        $organization=Organization::findOrFail($org);
        $plan=PlanCatalog::plan($org);$plans=PlanCatalog::PLANS;
        $connections=DB::table('tool_connections')->where('organization_id',$org);
        $usage=[
            'connections'=>['Polling connections',(clone $connections)->count()],
            'webhook_sources'=>['Webhook sources',DB::table('webhook_sources')->where('organization_id',$org)->count()],
            'mcp_connections'=>['MCP connections',DB::table('mcp_connections')->where('organization_id',$org)->count()],
            'events'=>['Stored events',ResourceLimits::events($org)],
            'daily_syncs'=>['Retained sync runs today (UTC)',DB::table('sync_runs')->whereIn('tool_connection_id',(clone $connections)->select('id'))->where('created_at','>=',now()->utc()->startOfDay())->count()],
            'members'=>['Members and reserved invitations',User::where('organization_id',$org)->count()+MemberInvitation::where('organization_id',$org)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at','>',now())->count()],
        ];
        $limits=[];
        foreach($usage as $key=>$row){$limits[$key]=$key==='members'?min((int)$organization->max_employees,PlanCatalog::cap('members',$org)):ResourceLimits::limit($key,$org);}
        $changes=DB::table('workspace_plan_changes')->where('organization_id',$org)->orderByDesc('id')->limit(10)->get();
        return view('portal.billing',compact('plan','plans','usage','limits','changes'));
    }
}
