<?php
namespace App\Http\Controllers;
use App\Portal\WorkspaceReports;
use App\Portal\DashboardPreferences;
use Illuminate\Http\Request;
final class WorkspaceReportController extends Controller {
    public function index(Request $request,WorkspaceReports $reports){
        $types=$reports->available($request->user());
        $data=$request->validate(['type'=>['nullable','in:projects,activity,operations'],'days'=>['nullable','integer','in:7,30,90']]);
        $type=$data['type']??'projects';$days=(int)($data['days']??7);
        $report=$reports->build($request->user(),$type,$days);
        return view('portal.reports',compact('types','type','days','report'));
    }
    public function export(Request $request,WorkspaceReports $reports){
        $data=$request->validate(['type'=>['required','in:projects,activity,operations'],'days'=>['nullable','integer','in:7,30,90']]);
        $report=$reports->build($request->user(),$data['type'],(int)($data['days']??7));
        return response()->streamDownload(function()use($report){
            $out=fopen('php://output','w');
            foreach([['Report',$report['title']],['Scope',$report['scope']],['Generated UTC',$report['at']],['Metric','Count'],...$report['rows']] as $row){
                fputcsv($out,array_map(fn($value)=>WorkspaceReports::csvCell((string)$value),$row),',','"','');
            }
            fclose($out);
        },'fluxveritas-'.$data['type'].'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'no-store']);
    }
    public function preferences(Request $request,DashboardPreferences $preferences){
        $available=$preferences->available($request->user());
        $selected=$preferences->get($request);
        return view('portal.dashboard-preferences',compact('available','selected'));
    }
    public function savePreferences(Request $request,DashboardPreferences $preferences){
        $data=$request->validate(['sections'=>['sometimes','array','max:5'],'sections.*'=>['string','distinct','in:projects,activity,operations,attention,modules'],'days'=>['required','integer','in:7,30,90']]);
        $preferences->save($request,$data['sections']??[],(int)$data['days']);
        return redirect()->route('dashboard');
    }
    public function resetPreferences(Request $request,DashboardPreferences $preferences){
        $preferences->reset($request);
        return redirect()->route('dashboard');
    }
}
