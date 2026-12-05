<?php
namespace App\Http\Controllers;
use App\Portal\ConflictDetector;
use App\Portal\EntityMapping;
use Illuminate\Http\Request;
final class ConflictController extends Controller {
    public function index(Request $request,EntityMapping $mapping){
        $entities=$mapping->scope($request->user())->orderByDesc('id')->simplePaginate(25);
        return view('portal.conflicts',compact('entities'));
    }
    public function show(Request $request,int $id,ConflictDetector $detector){
        return view('portal.entity-conflicts',['scan'=>$detector->scan($request->user(),$id)]);
    }
    public function add(Request $request,int $id,ConflictDetector $detector,EntityMapping $mapping){
        $mapping->scope($request->user());
        $data=$request->validate(['left_type'=>['required','in:connection,webhook_source'],'right_type'=>['required','in:connection,webhook_source'],
            'left_id'=>['required','integer','min:1'],'right_id'=>['required','integer','min:1'],'confirm'=>['accepted']]);
        $detector->addComparison($request->user(),$id,$data);
        return redirect()->route('conflicts.show',$id)->with('status','Shared event ID namespace confirmed.');
    }
    public function remove(Request $request,int $id,int $pairId,ConflictDetector $detector){
        $detector->removeComparison($request->user(),$id,$pairId);
        return redirect()->route('conflicts.show',$id)->with('status','Comparison removed.');
    }
}
