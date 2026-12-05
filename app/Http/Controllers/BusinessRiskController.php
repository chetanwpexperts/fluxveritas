<?php
namespace App\Http\Controllers;
use App\Portal\BusinessRisk;
use Illuminate\Http\Request;
final class BusinessRiskController extends Controller {
    public function index(Request $request,BusinessRisk $risk){
        abort_unless($request->user()->role==='owner',403);
        $data=$request->validate(['entity_page'=>['nullable','integer','between:1,20']]);
        return view('portal.risk',['risk'=>$risk->analyze($request->user(),(int)($data['entity_page']??1))]);
    }
}
