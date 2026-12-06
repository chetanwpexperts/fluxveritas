<?php
namespace App\Http\Controllers;
use App\Portal\FormChallenge;
use Illuminate\Http\Request;

final class FormChallengeController extends Controller
{
    public function refresh(Request $request)
    {
        $data=$request->validate([
            'purpose'=>'required|in:login,register,forgot,reset,join',
            'mode'=>'required|in:image,text',
        ]);
        return response()->json(app(FormChallenge::class)->issue($request,$data['purpose'],$data['mode']))
            ->header('Cache-Control','private, no-store');
    }
}
