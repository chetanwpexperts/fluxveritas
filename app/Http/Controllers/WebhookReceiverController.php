<?php
namespace App\Http\Controllers;
use App\FluxConnect\WebhookMapper;
use App\FluxConnect\WebhookProviders;
use App\Portal\ResourceLimits;
use App\Models\WebhookSource;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class WebhookReceiverController extends Controller {
    public function receive(Request $request,string $publicId,WebhookMapper $mapper){
        $raw=$request->getContent();
        abort_if(strlen($raw)>65536,413);
        abort_unless($request->isJson(),415);
        $source=WebhookSource::where('public_id',$publicId)->whereIn('organization_id',\Illuminate\Support\Facades\DB::table('organizations')->whereNull('suspended_at')->select('id'))->first();
        $provider=$source?->provider??'outraq';
        if($provider==='outraq'){
            $timestamp=$request->header('X-Flux-Timestamp','');
            $signature=$request->header('X-Flux-Signature','');
            abort_unless(preg_match('/\\A[0-9]{10}\\z/',$timestamp)&&abs(now()->timestamp-(int)$timestamp)<=300&&preg_match('/\\A[a-f0-9]{64}\\z/',$signature),401);
            abort_unless($source&&hash_equals(hash_hmac('sha256',$timestamp.'.'.$raw,$source->secret),$signature),401);
        } else {
            // Shopify and Razorpay sign the raw body with their own schemes; replays are stopped by their unique event IDs.
            abort_unless($source&&WebhookProviders::verified($provider,$request,$raw,$source->secret),401);
        }
        try {
            $payload=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if(!is_array($payload)||array_is_list($payload)){throw new \InvalidArgumentException();}
            $event=$provider==='outraq'?$mapper->map($payload,$source->mapping):WebhookProviders::event($provider,$request,$payload);
        } catch(\Exception){return response()->json(['error'=>'Invalid event payload'],422);}
        $created=DB::transaction(function() use($source,$event){
            ResourceLimits::lock((int)$source->organization_id);
            $current=WebhookSource::whereKey($source->id)->lockForUpdate()->first();
            abort_unless($current&&$current->getRawOriginal('secret')===$source->getRawOriginal('secret')&&$current->mapping===$source->mapping&&$current->provider===$source->provider,401);
            if(WebhookEvent::where('webhook_source_id',$current->id)->where('external_id',$event['external_id'])->exists()){return false;}
            abort_if(ResourceLimits::events((int)$source->organization_id)>=ResourceLimits::limit('events',(int)$source->organization_id),429,'Workspace event limit reached.');
            return WebhookEvent::firstOrCreate(['webhook_source_id'=>$current->id,'external_id'=>$event['external_id']],['kind'=>$event['kind'],'occurred_at'=>$event['occurred_at']])->wasRecentlyCreated;
        });
        return response()->json(['accepted'=>true,'duplicate'=>!$created],$created?201:200);
    }
}
