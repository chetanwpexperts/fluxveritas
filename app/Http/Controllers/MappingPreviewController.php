<?php
namespace App\Http\Controllers;
use App\FluxConnect\WebhookMapper;
use App\FluxConnect\RestPayloadMapper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
final class MappingPreviewController extends Controller {
    public function index(Request $request){
        abort_unless($request->user()->role==='owner',403);
        return response()->view('portal.mapping-preview',['events'=>null,'error'=>null,'fields'=>$this->defaults()])->header('Cache-Control','no-store');
    }
    private function defaults(): array {
        return ['mode'=>'rest','items_path'=>'','external_id'=>'id','kind'=>'type','occurred_at'=>'timestamp'];
    }
    public function preview(Request $request,WebhookMapper $webhook,RestPayloadMapper $rest){
        abort_unless($request->user()->role==='owner',403);
        // Do not flash or redisplay sample input, even when validation fails.
        $rules=['mode'=>'required|in:rest,webhook','sample'=>'required|string|max:65536',
            'items_path'=>['nullable','string','max:160','regex:'.WebhookMapper::PATH_PATTERN]];
        foreach(WebhookMapper::FIELDS as $field){$rules[$field]=['required','string','max:160','regex:'.WebhookMapper::PATH_PATTERN];}
        $validator=Validator::make($request->only(array_keys($rules)),$rules);
        $fields=$this->defaults();$events=null;$error=null;
        if($validator->fails()){$error='Check the sample size, mode and field paths.';}
        else {
            $data=$validator->validated();
            $fields=array_intersect_key($data,$fields)+$fields;
            try {
                if(strlen($data['sample'])>65536){throw new \InvalidArgumentException();}
                $payload=json_decode($data['sample'],true,32,JSON_THROW_ON_ERROR);
                $mapping=array_intersect_key($data,array_flip(WebhookMapper::FIELDS));
                if($data['mode']==='webhook'){
                    if(!is_array($payload)||array_is_list($payload)){throw new \InvalidArgumentException();}
                    $events=[$webhook->map($payload,$mapping)];
                }else{
                    $events=$rest->map($payload,['items_path'=>$data['items_path']??'','mapping'=>$mapping]);
                }
            }catch(\Throwable){$events=null;$error='Sample could not be normalized. Check JSON structure, string IDs, event types and ISO-8601 timestamps.';}
        }
        return response()->view('portal.mapping-preview',compact('events','error','fields'),$error?422:200)->header('Cache-Control','no-store');
    }
}
