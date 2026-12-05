<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
final class PortalSecurityHeaders {
    public function handle(Request $request,Closure $next){
        $response=$next($request);
        $response->headers->set('X-Content-Type-Options','nosniff');
        $response->headers->set('X-Frame-Options','DENY');
        $response->headers->set('Referrer-Policy','no-referrer');
        $response->headers->set('Permissions-Policy','camera=(), microphone=(), geolocation=()');
        if($request->user()||$request->is('login','register','join','forgot-password','reset-password/*','email/*')){
            $response->headers->set('Cache-Control','private, no-store');
        }
        if($request->route()&&$request->route()->getName()!=='webhooks.receive'&&!$request->is('/','up')){
            $response->headers->set('Content-Security-Policy',"default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
        }
        return $response;
    }
}
