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
        // Google Sheets sends through an Apps Script that signs like any OutraqHQ source.
        if($provider==='outraq'||$provider==='sheets'){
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
            $events=match($provider){
                'outraq','sheets'=>[$mapper->map($payload,$source->mapping)],
                'whatsapp'=>WebhookProviders::whatsappEvents($payload),
                default=>[WebhookProviders::event($provider,$request,$payload)],
            };
        } catch(\Exception){return response()->json(['error'=>'Invalid event payload'],422);}
        if($events===[]){
            // Signed but nothing we track (for example a profile change): acknowledge so the sender does not retry.
            return response()->json(['accepted'=>true,'events'=>0],200);
        }
        $created=DB::transaction(function() use($source,$events){
            ResourceLimits::lock((int)$source->organization_id);
            $current=WebhookSource::whereKey($source->id)->lockForUpdate()->first();
            abort_unless($current&&$current->getRawOriginal('secret')===$source->getRawOriginal('secret')&&$current->mapping===$source->mapping&&$current->provider===$source->provider,401);
            $new=0;
            foreach($events as $event){
                if(WebhookEvent::where('webhook_source_id',$current->id)->where('external_id',$event['external_id'])->exists()){continue;}
                abort_if(ResourceLimits::events((int)$source->organization_id)>=ResourceLimits::limit('events',(int)$source->organization_id),429,'Workspace event limit reached.');
                $new+=(int)WebhookEvent::firstOrCreate(['webhook_source_id'=>$current->id,'external_id'=>$event['external_id']],['kind'=>$event['kind'],'occurred_at'=>$event['occurred_at']])->wasRecentlyCreated;
            }
            return $new;
        });
        // Single-event sources keep their original response; WhatsApp also reports how many events were new.
        $body=['accepted'=>true,'duplicate'=>$created===0]+($provider==='whatsapp'?['events'=>$created]:[]);
        return response()->json($body,$created>0?201:200);
    }
    /** Meta checks the address once when the webhook is added: echo hub.challenge if the verify token matches. */
    public function handshake(Request $request,string $publicId){
        $source=WebhookSource::where('public_id',$publicId)->where('provider','whatsapp')
            ->whereIn('organization_id',DB::table('organizations')->whereNull('suspended_at')->select('id'))->first();
        $mode=(string)$request->query('hub_mode',$request->query('hub.mode',''));
        $token=(string)$request->query('hub_verify_token',$request->query('hub.verify_token',''));
        $challenge=(string)$request->query('hub_challenge',$request->query('hub.challenge',''));
        abort_unless($source&&$mode==='subscribe'&&preg_match('/\A[A-Za-z0-9_-]{1,128}\z/',$challenge)
            &&hash_equals(WebhookProviders::whatsappVerifyToken($source->public_id),$token),403);
        return response($challenge,200)->header('Content-Type','text/plain; charset=UTF-8')->header('X-Content-Type-Options','nosniff');
    }
}
