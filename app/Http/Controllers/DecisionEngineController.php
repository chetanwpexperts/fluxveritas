<?php
namespace App\Http\Controllers;
use App\Portal\DecisionEngine;
use Illuminate\Http\Request;
final class DecisionEngineController extends Controller {
    public function index(Request $request,DecisionEngine $engine){
        abort_unless($request->user()->role==='owner',403);
        $data=$request->validate(['entity_page'=>['nullable','integer','between:1,20']]);
        return view('portal.decisions',['analysis'=>$engine->analyze($request->user(),(int)($data['entity_page']??1))]);
    }
}
