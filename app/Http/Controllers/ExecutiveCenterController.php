<?php
namespace App\Http\Controllers;
use App\Portal\ExecutiveCenter;
use Illuminate\Http\Request;
final class ExecutiveCenterController extends Controller {
    public function index(Request $request,ExecutiveCenter $center){
        abort_unless($request->user()->role==='owner',403);
        $data=$request->validate(['entity_page'=>['nullable','integer','between:1,20']]);
        return response()->view('portal.executive-center',['brief'=>$center->snapshot($request->user(),(int)($data['entity_page']??1))])
            ->header('Cache-Control','private, no-store');
    }
}
