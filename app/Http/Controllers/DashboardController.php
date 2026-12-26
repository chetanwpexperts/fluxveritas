<?php
namespace App\Http\Controllers;
use App\Models\Organization;
use App\Portal\ProjectAccess;
use App\Portal\Permissions;
use App\FluxIntelligence\EventFeed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class DashboardController extends Controller {
    public function index(Request $request,ProjectAccess $access,EventFeed $feed,\App\Portal\CommandCenter $center,\App\Portal\DashboardPreferences $preferences){
        $user=$request->user();$org=(int)$user->organization_id;
        $organization=Organization::findOrFail($org);
        $projects=$access->projects($user);
        $metrics=[
            ['label'=>'Accessible projects','value'=>(clone $projects)->count(),'detail'=>'All project statuses'],
            ['label'=>'Open project tasks','value'=>DB::table('tasks')->whereIn('project_id',(clone $projects)->select('id'))->whereIn('status',['pending','in_progress'])->count(),'detail'=>'Accessible projects only'],
        ];
        if(Permissions::allows($user,'analytics.read')){
            $metrics[]=['label'=>'Observed events','value'=>$feed->period($org,30)->count(),'detail'=>'Last 30 UTC calendar days'];
        }
        if($user->role==='owner'){
            $metrics[]=['label'=>'Open alerts','value'=>DB::table('business_alerts as a')->join('business_rules as r','r.id','=','a.business_rule_id')->where('r.organization_id',$org)->whereNull('a.acknowledged_at')->count(),'detail'=>'Unacknowledged alerts'];
        }
        $display=$preferences->get($request);
        $command=$center->snapshot($user,$display['days']);
        $gettingStarted=app(\App\Portal\GettingStarted::class)->steps($user);
        return view('portal.dashboard',compact('organization','metrics','command','display','gettingStarted'));
    }
    public function dismissGettingStarted(Request $request,\App\Portal\GettingStarted $gettingStarted){
        $gettingStarted->dismiss($request->user());
        return redirect()->route('dashboard')->with('status','Getting started checklist hidden.');
    }
}
