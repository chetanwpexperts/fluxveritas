<?php
namespace App\Http\Controllers;
use App\FluxConnect\RestEndpointPolicy;
use App\FluxConnect\WebhookMapper;
use App\Models\ToolConnection;
use Illuminate\Http\Request;
final class RestConnectionController extends Controller {
    public function save(Request $request,RestEndpointPolicy $policy){
        abort_unless($request->user()->role==='owner',403);
        $rules=['resource'=>['required','string','max:200'],'credential'=>['required','string','max:4096'],
            'header_name'=>['required','in:Authorization,X-API-Key'],
            'items_path'=>['nullable','string','max:160','regex:'.WebhookMapper::PATH_PATTERN]];
        foreach(WebhookMapper::FIELDS as $field){$rules[$field]=['required','string','max:160','regex:'.WebhookMapper::PATH_PATTERN];}
        $data=$request->validate($rules);
        try{$policy->host($data['resource']);}catch(\InvalidArgumentException){return back()->withErrors(['resource'=>'Endpoint is not approved.']);}
        ToolConnection::updateOrCreate(['organization_id'=>$request->user()->organization_id,'driver'=>'rest','resource'=>$data['resource']],[
            'credential'=>$data['credential'],'settings'=>['header_name'=>$data['header_name'],'items_path'=>$data['items_path']??'','mapping'=>array_intersect_key($data,array_flip(WebhookMapper::FIELDS))],
            'last_synced_at'=>null,'auto_sync'=>false,'next_sync_at'=>null
        ]);
        return back()->with('status','REST connection saved. Queue a sync to verify access.');
    }
}
