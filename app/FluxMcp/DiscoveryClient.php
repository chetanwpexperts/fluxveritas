<?php
namespace App\FluxMcp;
use App\Models\McpConnection;
use Illuminate\Support\Facades\Http;
use RuntimeException;
final class DiscoveryClient {
    private const VERSION='2025-06-18';
    public function __construct(private EndpointPolicy $policy){}
    private function session(McpConnection $connection): array {
        $host=$this->policy->host($connection->endpoint);
        $ip=$this->policy->resolve($host);
        if(!extension_loaded('curl')){throw new RuntimeException('MCP requires cURL.');}
        $send=function(array $payload,?string $session=null,?string $version=null)use($connection,$host,$ip){
            $headers=['Accept'=>'application/json, text/event-stream'];
            if($session!==null){$headers['Mcp-Session-Id']=$session;}
            if($version!==null){$headers['MCP-Protocol-Version']=$version;}
            return Http::asJson()->withHeaders($headers)->withToken($connection->credential)
                ->connectTimeout(5)->timeout(10)->withOptions([
                    'allow_redirects'=>false,'proxy'=>'','stream'=>false,
                    'curl'=>[CURLOPT_RESOLVE=>[$host.':443:'.$ip],CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4],
                    'progress'=>static function($total,$downloaded){if($total>262144||$downloaded>262144){throw new RuntimeException('MCP response too large.');}},
                ])->post($connection->endpoint,$payload);
        };
        $init=$send(['jsonrpc'=>'2.0','id'=>1,'method'=>'initialize','params'=>['protocolVersion'=>self::VERSION,'capabilities'=>(object)[],'clientInfo'=>['name'=>'FluxVeritas','version'=>'0.1']]]);
        $result=$this->result($init,1);
        $version=$result['protocolVersion']??null;
        if($version!==self::VERSION||!array_key_exists('tools',$result['capabilities']??[])){throw new RuntimeException('Unsupported MCP capabilities or protocol.');}
        $session=$init->header('Mcp-Session-Id')?:null;
        if($session!==null&&!preg_match('/\\A[!-~]{1,200}\\z/',$session)){throw new RuntimeException('Invalid session.');}
        $ack=$send(['jsonrpc'=>'2.0','method'=>'notifications/initialized'],$session,$version);
        if($ack->status()!==202){throw new RuntimeException('MCP initialization not acknowledged.');}
        return [$send,$session,$version];
    }
    public function call(McpConnection $connection,string $tool,\stdClass $arguments): array {
        [$send,$session,$version]=$this->session($connection);
        return $this->result($send(['jsonrpc'=>'2.0','id'=>2,'method'=>'tools/call','params'=>['name'=>$tool,'arguments'=>$arguments]],$session,$version),2);
    }
    public function discover(McpConnection $connection): array {
        [$send,$session,$version]=$this->session($connection);
        $list=$this->result($send(['jsonrpc'=>'2.0','id'=>2,'method'=>'tools/list','params'=>(object)[]],$session,$version),2);
        $tools=$list['tools']??null;
        if(!is_array($tools)||!array_is_list($tools)||count($tools)>100){throw new RuntimeException('Invalid tool list.');}
        $names=[];
        foreach($tools as $tool){
            $name=$tool['name']??null;
            if(!is_string($name)||!preg_match('/\\A[A-Za-z0-9_.-]{1,128}\\z/',$name)){throw new RuntimeException('Invalid tool name.');}
            $names[]=$name;
        }
        // Never store descriptions, schemas, prompts or server instructions.
        return ['names'=>array_values(array_unique($names)),'partial'=>!empty($list['nextCursor'])];
    }
    private function result($response,int $id): array {
        if(!$response->successful()||strlen($response->body())>262144||!str_starts_with(strtolower($response->header('Content-Type')??''),'application/json')){
            throw new RuntimeException('Expected bounded JSON MCP response.');
        }
        $data=json_decode($response->body(),true,32,JSON_THROW_ON_ERROR);
        if(($data['jsonrpc']??null)!=='2.0'||($data['id']??null)!==$id||isset($data['error'])||!is_array($data['result']??null)){
            throw new RuntimeException('Invalid JSON-RPC response.');
        }
        return $data['result'];
    }
}
