<?php
namespace App\Portal;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class FormChallenge
{
    public function issue(Request $request, string $purpose, string $mode='image'): array
    {
        $id=bin2hex(random_bytes(24));
        $left=random_int(12,49);
        $right=random_int(3,29);
        $alphabet='ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code='';
        for($i=0;$i<6;$i++)$code.=$alphabet[random_int(0,strlen($alphabet)-1)];
        $answer=$mode==='text'?(string)($left+$right):$code;
        $image=$mode==='image'?base64_encode(app(CaptchaImage::class)->png($code)):null;
        $session=$request->session()->getId();
        $key=$this->key($session,$purpose,$id);
        Cache::put($key,[
            'answer'=>hash_hmac('sha256',$answer,config('app.key')),
            'issued'=>now()->timestamp,
            'mode'=>$mode,
        ],now()->addMinutes(5));
        return ['id'=>$id,'mode'=>$mode,'image'=>$image,'question'=>$mode==='text'?"What is $left + $right?":null];
    }

    public function consume(Request $request,string $purpose): bool
    {
        $id=$request->input('challenge_id');
        $answer=$request->input('challenge_answer');
        if(!is_string($id)||!preg_match('/\A[a-f0-9]{48}\z/',$id))return false;
        $key=$this->key($request->session()->getId(),$purpose,$id);
        // Cache::pull alone is not atomic. Lock across workers before consuming.
        return Cache::lock($key.':lock',10)->get(function()use($key,$answer,$request){
            $record=Cache::pull($key);
            if(!is_array($record)||!is_string($answer)||strlen($answer)>6)return false;
            if($request->filled('website_url')||is_array($request->input('website_url')))return false;
            $age=now()->timestamp-$record['issued'];
            if($age<2||$age>=300)return false;
            $answer=strtoupper(trim($answer));
            if($record['mode']==='text'){
                if(!preg_match('/\A[0-9]{1,3}\z/',$answer))return false;
                $answer=(string)(int)$answer;
            }elseif(!preg_match('/\A[A-HJ-NP-Z2-9]{6}\z/',$answer))return false;
            return hash_equals($record['answer'],hash_hmac('sha256',$answer,config('app.key')));
        })===true;
    }

    private function key(string $session,string $purpose,string $id): string
    {
        return 'public-form-challenge:'.hash_hmac('sha256',$session.'|'.$purpose.'|'.$id,config('app.key'));
    }
}
