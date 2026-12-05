<?php
namespace App\Http\Controllers;
use App\Models\WebhookSource;
use App\Models\WebhookEvent;
use App\FluxConnect\WebhookMapper;
use Illuminate\Http\Request;
use App\Portal\ResourceLimits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class WebhookSourceController extends Controller {
    private function org(Request $request): int {
        abort_unless($request->user()->role==='owner',403);
        return (int)$request->user()->organization_id;
    }
    public function index(Request $request){
        $sources=WebhookSource::where('organization_id',$this->org($request))->orderBy('id')->simplePaginate(25,['id','public_id','name']);
        $counts=WebhookEvent::whereIn('webhook_source_id',$sources->getCollection()->pluck('id'))->selectRaw('webhook_source_id,count(*) as total')->groupBy('webhook_source_id')->pluck('total','webhook_source_id');
        return view('portal.webhooks',compact('sources','counts'));
    }
    public function create(Request $request){
        $org=$this->org($request);
        $rules=['name'=>['required','string','max:120']];
        foreach(WebhookMapper::FIELDS as $field){$rules[$field]=['required','string','max:160','regex:'.WebhookMapper::PATH_PATTERN];}
        $data=$request->validate($rules);
        $source=DB::transaction(function()use($org,$data){
            ResourceLimits::lock($org);
            abort_if(WebhookSource::where('organization_id',$org)->count()>=ResourceLimits::limit('webhook_sources',$org),429,'Workspace webhook source limit reached.');
            return WebhookSource::create(['organization_id'=>$org,'public_id'=>(string)Str::uuid(),'name'=>$data['name'],'secret'=>bin2hex(random_bytes(32)),'mapping'=>array_intersect_key($data,array_flip(WebhookMapper::FIELDS))]);
        });
        return response()->view('portal.webhook-secret',['source'=>$source])->header('Cache-Control','no-store');
    }
    public function rotate(Request $request,int $id){
        $source=WebhookSource::where('organization_id',$this->org($request))->findOrFail($id);
        $source->update(['secret'=>bin2hex(random_bytes(32))]);
        return response()->view('portal.webhook-secret',['source'=>$source])->header('Cache-Control','no-store');
    }
    public function remove(Request $request,int $id){
        WebhookSource::where('organization_id',$this->org($request))->findOrFail($id)->delete();
        return redirect()->route('webhooks.index')->with('status','Webhook source and events deleted.');
    }
}
