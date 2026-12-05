<?php
namespace App\FluxConnect;
use RuntimeException;
final class RestPayloadMapper {
    public function __construct(private WebhookMapper $mapper){}
    public function map(mixed $payload,array $settings): array {
        $path=$settings['items_path']??'';
        if($path!==''&&!preg_match(WebhookMapper::PATH_PATTERN,$path)){throw new RuntimeException('Invalid items path.');}
        $rows=$path===''?$payload:data_get($payload,$path);
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>100){throw new RuntimeException('Expected a list of up to 100 records.');}
        $events=[];
        foreach($rows as $row){
            if(!is_array($row)){throw new RuntimeException('Invalid REST record.');}
            $event=$this->mapper->map($row,$settings['mapping']??[]);
            if(strlen($event['kind'])>50){throw new RuntimeException('Event type too long.');}
            $events[]=$event+['metadata'=>[]];
        }
        return $events;
    }
}
