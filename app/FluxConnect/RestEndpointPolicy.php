<?php
namespace App\FluxConnect;
use InvalidArgumentException;
use RuntimeException;
class RestEndpointPolicy {
    public function host(string $url): string {
        $parts=parse_url($url);
        if (!is_array($parts)||($parts['scheme']??null)!=='https'||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])||isset($parts['port'])||isset($parts['query'])||
            preg_match('/[\\x00-\\x20\\x7f\\\\\\\\]/',$url)) {
            throw new InvalidArgumentException('Use an approved HTTPS endpoint without credentials, query or port.');
        }
        $host=$parts['host']??'';
        if (!preg_match('/\\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\\z/',$host)||!str_contains($host,'.')||
            filter_var($host,FILTER_VALIDATE_IP)||!in_array($host,config('fluxconnect.rest_hosts',[]),true)) {
            throw new InvalidArgumentException('Endpoint host is not approved.');
        }
        return $host;
    }
    public function resolve(string $host): string {
        $records=dns_get_record($host,DNS_A);
        if (!$records) { throw new RuntimeException('Endpoint DNS unavailable.'); }
        $ips=array_column($records,'ip');
        if (!$ips) { throw new RuntimeException('Endpoint DNS unavailable.'); }
        foreach($ips as $ip){
            if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE)){
                throw new RuntimeException('Endpoint must resolve to globally routable IPv4.');
            }
        }
        return $ips[0];
    }
}
