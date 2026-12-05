<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
final class RequireCanonicalHost {
    public function handle(Request $request,Closure $next){
        if(app()->environment('production')){
            $host=parse_url((string)config('app.url'),PHP_URL_HOST);
            abort_unless(is_string($host)&&strcasecmp($host,$request->getHost())===0,400,'Invalid host.');
        }
        return $next($request);
    }
}
