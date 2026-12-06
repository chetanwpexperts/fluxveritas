<?php
namespace App\Http\Middleware;

use App\Portal\FormChallenge;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final class VerifyFormChallenge
{
    public function handle(Request $request, Closure $next, string $purpose)
    {
        // Existing anonymous IP throttle runs before this middleware.
        // Additional per-account bound is independent of source IP.
        $email=$request->input('email');
        if(is_string($email)&&strlen($email)<=255&&filter_var($email,FILTER_VALIDATE_EMAIL)){
            $key='public-form-account:'.$purpose.':'.hash_hmac('sha256',strtolower(trim($email)),config('app.key'));
            if(RateLimiter::tooManyAttempts($key,10))abort(429,'Too many requests. Try again later.');
            RateLimiter::hit($key,60);
        }
        if(!app(FormChallenge::class)->consume($request,$purpose)){
            throw ValidationException::withMessages(['challenge_answer'=>'Security check failed or expired. Please solve the new challenge.']);
        }
        return $next($request);
    }
}
