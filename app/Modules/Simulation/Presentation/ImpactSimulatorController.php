<?php
namespace App\Modules\Simulation\Presentation;
use App\Http\Controllers\Controller;
use App\Portal\BusinessGoals;
use App\Portal\ImpactSimulator;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
final class ImpactSimulatorController extends Controller {
    public function index(Request $request,BusinessGoals $goals){
        $items=$goals->scope($request->user())->where('status','active')->orderByDesc('id')->simplePaginate(25);
        return view('portal.simulation-index',compact('items'));
    }
    public function show(Request $request,int $id,ImpactSimulator $simulator){
        return view('portal.simulation',['base'=>$simulator->baseline($request->user(),$id),'results'=>null,'currency'=>'USD','inputs'=>[]]);
    }
    public function compare(Request $request,int $id,ImpactSimulator $simulator,BusinessGoals $goals){
        $goals->scope($request->user())->findOrFail($id);
        $data=$request->validate([
            'currency'=>['required','in:USD,EUR,GBP,INR'],
            'scenarios'=>['required','array','min:2','max:3'],
            'scenarios.*'=>['required','array:name,low,expected,high,cost_minor,benefit_minor,hours'],
            'scenarios.*.name'=>['required','string','max:80'],
            'scenarios.*.low'=>['required','integer','between:-1000000,1000000'],
            'scenarios.*.expected'=>['required','integer','between:-1000000,1000000'],
            'scenarios.*.high'=>['required','integer','between:-1000000,1000000'],
            'scenarios.*.cost_minor'=>['required','integer','between:0,1000000000'],
            'scenarios.*.benefit_minor'=>['required','integer','between:0,1000000000'],
            'scenarios.*.hours'=>['required','integer','between:0,100000'],
        ]);
        foreach($data['scenarios'] as $key=>$scenario){
            if((int)$scenario['low']>(int)$scenario['expected']||(int)$scenario['expected']>(int)$scenario['high']){
                throw ValidationException::withMessages(['scenarios.'.$key.'.expected'=>'Improvement assumptions must be ordered low ≤ expected ≤ high.']);
            }
        }
        $base=$simulator->compare($request->user(),$id,array_values($data['scenarios']));
        return view('portal.simulation',['base'=>$base,'results'=>$base['results'],'currency'=>$data['currency'],'inputs'=>array_values($data['scenarios'])]);
    }
}
