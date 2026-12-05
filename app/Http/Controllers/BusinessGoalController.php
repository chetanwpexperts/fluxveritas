<?php
namespace App\Http\Controllers;
use App\Portal\BusinessGoals;
use App\Models\BusinessGoalObservation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
final class BusinessGoalController extends Controller {
    public function index(Request $request,BusinessGoals $engine){
        $goals=$engine->scope($request->user())->orderByDesc('id')->simplePaginate(25);
        $metrics=BusinessGoals::METRICS;
        $latest=BusinessGoalObservation::whereIn('id',BusinessGoalObservation::whereIn('business_goal_id',$goals->getCollection()->pluck('id'))->selectRaw('max(id)')->groupBy('business_goal_id'))->get()->keyBy('business_goal_id');
        return view('portal.business-goals',compact('goals','metrics','latest'));
    }
    public function create(Request $request,BusinessGoals $engine){
        $engine->scope($request->user());
        $data=$request->validate(['title'=>['required','string','max:150'],'metric'=>['required',Rule::in(array_keys(BusinessGoals::METRICS))],
            'target'=>['required','integer','min:0','max:1000000'],'due_date'=>['required','date_format:Y-m-d','after_or_equal:'.now()->utc()->toDateString()]]);
        $goal=$engine->create($request->user(),$data);
        return redirect()->route('goals.show',$goal->id)->with('status','Goal created with baseline observation.');
    }
    public function show(Request $request,int $id,BusinessGoals $engine){
        $goal=$engine->scope($request->user())->findOrFail($id);
        $metric=BusinessGoals::METRICS[$goal->metric];
        $history=BusinessGoalObservation::where('business_goal_id',$id)->orderByDesc('id')->simplePaginate(25);
        $baseline=BusinessGoalObservation::where('business_goal_id',$id)->orderBy('id')->first();
        return view('portal.business-goal',compact('goal','metric','history','baseline'));
    }
    public function observe(Request $request,int $id,BusinessGoals $engine){
        $engine->observe($request->user(),$id);
        return redirect()->route('goals.show',$id)->with('status','Observation recorded.');
    }
    public function archive(Request $request,int $id,BusinessGoals $engine){
        $engine->archive($request->user(),$id);
        return redirect()->route('goals.show',$id)->with('status','Goal archived. History retained.');
    }
}
