<?php
namespace App\Http\Controllers;
use App\Portal\PlanCatalog;
use App\Portal\WorkspaceUsage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class BillingController extends Controller {
    public function index(Request $request){
        abort_unless($request->user()->role==='owner',403);
        $org=(int)$request->user()->organization_id;
        $plan=PlanCatalog::plan($org);$plans=PlanCatalog::PLANS;
        [$usage,$limits]=WorkspaceUsage::for($org);
        $changes=DB::table('workspace_plan_changes')->where('organization_id',$org)->orderByDesc('id')->limit(10)->get();
        $offerEnds=\App\Portal\LaunchOffer::endsAt($org);$offerStatus=\App\Portal\LaunchOffer::status($org);
        return view('portal.billing',compact('plan','plans','usage','limits','changes','offerEnds','offerStatus'));
    }
}
