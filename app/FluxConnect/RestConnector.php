<?php
namespace App\FluxConnect;
use App\Models\ToolConnection;
use Illuminate\Support\Facades\Http;
use RuntimeException;
final class RestConnector implements Connector {
    public function __construct(private RestEndpointPolicy $policy,private WebhookMapper $mapper){}
    public function fetch(ToolConnection $connection): array {
        $settings=$connection->settings??[];
        $url=$connection->resource;
        $host=$this->policy->host($url);
        $ip=$this->policy->resolve($host);
        if (!extension_loaded('curl')) { throw new RuntimeException('REST requires cURL.'); }
        $request=Http::acceptJson()->withToken($connection->credential)
            ->connectTimeout(5)->timeout(20)->withOptions([
                'allow_redirects'=>false,'proxy'=>'','stream'=>false,
                'curl'=>[CURLOPT_RESOLVE=>[$host.':443:'.$ip],CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4],
                'progress'=>static function($total,$downloaded){if($total>1048576||$downloaded>1048576){throw new RuntimeException('REST response too large.');}},
            ]);
        if (($settings['header_name']??'')==='X-API-Key') {
            $request=Http::acceptJson()->withHeaders(['X-API-Key'=>$connection->credential])
                ->connectTimeout(5)->timeout(20)->withOptions([
                    'allow_redirects'=>false,'proxy'=>'','stream'=>false,
                    'curl'=>[CURLOPT_RESOLVE=>[$host.':443:'.$ip],CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4],
                    'progress'=>static function($total,$downloaded){if($total>1048576||$downloaded>1048576){throw new RuntimeException('REST response too large.');}},
                ]);
        }
        $response=$request->get($url);
        if(!$response->successful()||strlen($response->body())>1048576){throw new RuntimeException('REST request failed.');}
        $payload=json_decode($response->body(),true,32,JSON_THROW_ON_ERROR);
        return (new RestPayloadMapper($this->mapper))->map($payload,$settings);
    }
}
