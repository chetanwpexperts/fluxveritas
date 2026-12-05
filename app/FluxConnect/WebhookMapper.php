<?php
namespace App\FluxConnect;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
final class WebhookMapper {
    public const FIELDS=['external_id','kind','occurred_at'];
    public const PATH_PATTERN='/\\A[A-Za-z0-9_-]+(?:\\.[A-Za-z0-9_-]+){0,7}\\z/';
    public function map(array $payload,array $mapping): array {
        $out=[];
        foreach(self::FIELDS as $field){
            $path=$mapping[$field]??null;
            if(!is_string($path)||!preg_match(self::PATH_PATTERN,$path)){throw new InvalidArgumentException('Invalid mapping.');}
            $value=data_get($payload,$path);
            if(!is_string($value)){throw new InvalidArgumentException('Missing event field.');}
            $out[$field]=$value;
        }
        // Restrict identifiers to non-free-text tokens. Never store raw body.
        if(!preg_match('/\\A[A-Za-z0-9_:-]{1,191}\\z/',$out['external_id'])||
           !preg_match('/\\A[A-Za-z0-9_.:-]{1,80}\\z/',$out['kind'])||
           !preg_match('/\\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\\.[0-9]{1,6})?(?:Z|[+-][0-9]{2}:[0-9]{2})\\z/',$out['occurred_at'])){
            throw new InvalidArgumentException('Invalid normalized event.');
        }
        $out['occurred_at']=Carbon::parse($out['occurred_at'])->utc();
        return $out;
    }
}
