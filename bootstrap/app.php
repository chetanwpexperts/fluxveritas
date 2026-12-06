<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(\App\Http\Middleware\RequireCanonicalHost::class);
        $middleware->web(append:[\App\Http\Middleware\PortalSecurityHeaders::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Errors rendered outside the web middleware stack still need browser protections.
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response) {
            return \App\Http\Middleware\PortalSecurityHeaders::apply(request(), $response);
        });
        $exceptions->dontFlash(['challenge_id','challenge_answer','website_url','title','rationale','intended_outcome','notes','credential', 'password', 'password_confirmation', 'current_password', 'arguments', 'sample', 'question', 'token', 'resource', 'endpoint', 'secret', 'api_key']);
    })->create();
