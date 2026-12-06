<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
final class PortalSecurityHeaders {
    public function handle(Request $request,Closure $next){
        return self::apply($request,$next($request));
    }
    public static function apply(Request $request,\Symfony\Component\HttpFoundation\Response $response): \Symfony\Component\HttpFoundation\Response {
        $response->headers->set('X-Content-Type-Options','nosniff');
        $response->headers->set('X-Frame-Options','DENY');
        $response->headers->set('Referrer-Policy','no-referrer');
        $response->headers->set('Permissions-Policy','camera=(), microphone=(), geolocation=()');
        if($request->user()||$request->is('form-challenge','login','register','join','forgot-password','reset-password/*','email/*')){
            $response->headers->set('Cache-Control','private, no-store');
        }
        if(!$request->is('api/*','up')){
            $response->headers->set('Content-Security-Policy',"default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
        }
        return $response;
    }
}
