<?php
namespace App\Http\Controllers;
use App\Modules\Governance\Contracts\AgentActionLedger;
use App\Modules\Identity\Contracts\AgentRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class AgentController extends Controller {
    private function org(Request $request): int{
        abort_unless($request->user()->role==='owner',403);
        return (int)$request->user()->organization_id;
    }
    public function index(Request $request,AgentRegistry $agents,AgentActionLedger $ledger){
        $org=$this->org($request);
        $list=$agents->all($org,200);
        $activity=[];
        foreach($list as $agent){$activity[$agent['identity']]=$ledger->forAgent($org,$agent['identity'],10);}
        $members=DB::table('users')->where('organization_id',$org)->where('is_active',true)->orderBy('name')->limit(200)->get(['id','name']);
        $integrity=$ledger->verify($org);
        return view('portal.agents',compact('list','activity','members','integrity'));
    }
    public function lifecycle(Request $request,string $identity,string $action,AgentRegistry $agents){
        $org=$this->org($request);
        $data=$request->validate(['reason'=>['required','string','max:1000']]);
        abort_unless($agents->find($org,$identity),404);
        try{
            match($action){
                'suspend'=>$agents->suspend($org,$identity,$data['reason'],(int)$request->user()->id),
                'reinstate'=>$agents->reinstate($org,$identity,$data['reason'],(int)$request->user()->id),
                'revoke'=>$agents->revoke($org,$identity,$data['reason'],(int)$request->user()->id),
            };
        }catch(\InvalidArgumentException){
            abort(422);
        }catch(\LogicException){
            abort(409,'That change is not allowed from the agent\'s current status.');
        }
        return back()->with('status','Agent updated.');
    }
    public function sponsor(Request $request,string $identity,AgentRegistry $agents){
        $org=$this->org($request);
        $data=$request->validate(['sponsor'=>['required','integer','min:1'],'reason'=>['required','string','max:1000']]);
        abort_unless($agents->find($org,$identity),404);
        try{
            $agents->changeSponsor($org,$identity,(int)$data['sponsor'],$data['reason'],(int)$request->user()->id);
        }catch(\InvalidArgumentException){
            abort(422);
        }catch(\LogicException){
            abort(409,'A revoked agent cannot change sponsor.');
        }
        return back()->with('status','Sponsor updated.');
    }
}
