<?php
namespace App\Http\Controllers;
use App\Portal\OutcomeLearning;
use Illuminate\Http\Request;
final class OutcomeLearningController extends Controller {
    public function index(Request $request,OutcomeLearning $learning){
        return view('portal.outcome-learning',['summary'=>$learning->summarize($request->user())]);
    }
}
