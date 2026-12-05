<?php
namespace App\FluxMcp;
use App\FluxConnect\RestEndpointPolicy;
class EndpointPolicy extends RestEndpointPolicy {
    public function host(string $url): string {
        // Reuse strict URL syntax, but maintain an independent deployment allowlist.
        $parts=parse_url($url);
        if(!is_array($parts)||($parts['scheme']??null)!=='https'||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])||isset($parts['query'])||isset($parts['fragment'])||preg_match('/[\\x00-\\x20\\x7f\\\\\\\\]/',$url)){
            throw new \InvalidArgumentException('Invalid MCP endpoint.');
        }
        $host=$parts['host']??'';
        if(!preg_match('/\\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\\z/',$host)||!str_contains($host,'.')||filter_var($host,FILTER_VALIDATE_IP)||!in_array($host,config('fluxmcp.hosts',[]),true)){
            throw new \InvalidArgumentException('MCP host is not approved.');
        }
        return $host;
    }
}
