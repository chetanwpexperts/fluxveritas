<?php
namespace App\Http\Controllers;
use App\Portal\BusinessMemory;
use App\Models\BusinessDecisionReview;
use Illuminate\Http\Request;
final class BusinessMemoryController extends Controller {
    public function index(Request $request,BusinessMemory $memory){
        $decisions=$memory->scope($request->user())->select(['id','title','finding_key','status','captured_at','review_due_date'])->orderByDesc('id')->simplePaginate(25);
        return view('portal.business-memory',compact('decisions'));
    }
    public function create(Request $request,BusinessMemory $memory){
        $memory->scope($request->user());
        $data=$request->validate(['title'=>['required','string','max:150'],'rationale'=>['required','string','max:4000'],
            'intended_outcome'=>['required','string','max:2000'],'review_due_date'=>['nullable','date_format:Y-m-d','after_or_equal:today'],
            'finding_key'=>['required','in:overdue_tasks,sync_failures,unverified_connections,pending_approvals,activity_drop']]);
        $decision=$memory->create($request->user(),$data);
        return redirect()->route('memory.show',$decision->id)->with('status','Decision recorded. No action executed.');
    }
    public function show(Request $request,int $id,BusinessMemory $memory){
        $decision=$memory->scope($request->user())->findOrFail($id);
        $review=BusinessDecisionReview::where('business_decision_id',$decision->id)->first();
        return view('portal.business-decision',compact('decision','review'));
    }
    public function review(Request $request,int $id,BusinessMemory $memory){
        $memory->scope($request->user())->findOrFail($id);
        $data=$request->validate(['outcome'=>['required','in:achieved,partial,not_achieved,unknown'],'notes'=>['required','string','max:4000']]);
        $memory->review($request->user(),$id,$data);
        return redirect()->route('memory.show',$id)->with('status','Outcome review recorded.');
    }
}
