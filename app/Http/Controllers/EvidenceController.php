<?php
namespace App\Http\Controllers;
use App\Portal\EvidenceEngine;
use Illuminate\Http\Request;
final class EvidenceController extends Controller {
    public function index(Request $request,EvidenceEngine $engine){
        return view('portal.evidence',['scan'=>$engine->scan($request->user())]);
    }
}
