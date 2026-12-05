<?php
namespace App\Http\Controllers;
use App\Portal\BusinessAssistant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
final class BusinessAssistantController extends Controller {
    public function index(Request $request,BusinessAssistant $assistant){
        return $this->render($request,$assistant,null,null);
    }
    public function ask(Request $request,BusinessAssistant $assistant){
        $validator=Validator::make($request->only('question'),['question'=>['required','string','max:240']]);
        if($validator->fails()){return $this->render($request,$assistant,null,'Enter a question of up to 240 characters.',422);}
        return $this->render($request,$assistant,$assistant->answer($request->user(),$validator->validated()['question']),null);
    }
    private function render(Request $request,BusinessAssistant $assistant,?array $answer,?string $error,int $status=200){
        $examples=$assistant->examples($request->user());
        return response()->view('portal.business-assistant',compact('examples','answer','error'),$status)->header('Cache-Control','no-store');
    }
}
