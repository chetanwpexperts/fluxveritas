<?php
namespace App\Http\Controllers;
use App\FluxIntelligence\EventFeed;
use Illuminate\Http\Request;
final class IntelligenceController extends Controller {
    public function index(Request $request,EventFeed $feed){
        app(\App\Portal\AuditedPermission::class)->enforce($request->user(),'analytics.read');
        $data=$request->validate(['days'=>['nullable','integer','in:7,30,90'],'source'=>['nullable','in:github,gitlab,rest,webhook']]);
        $days=(int)($data['days']??30);
        $source=$data['source']??null;
        $org=(int)$request->user()->organization_id;
        $summary=$feed->summary($org,$days);
        $events=$feed->period($org,$days);
        if($source){$events->where('source_type',$source);}
        $timeline=$events->orderByDesc('occurred_at')->orderBy('channel')->orderByDesc('event_id')->simplePaginate(50)->withQueryString();
        return view('portal.intelligence',compact('summary','timeline','days','source'));
    }
}
