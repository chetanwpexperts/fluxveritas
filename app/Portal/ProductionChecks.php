<?php
namespace App\Portal;
final class ProductionChecks {
    public function failures(): array{
        $checks=[
            'APP_ENV must be production'=>app()->environment('production'),
            'APP_DEBUG must be false'=>!config('app.debug'),
            'APP_URL must be canonical HTTPS'=>filter_var(config('app.url'),FILTER_VALIDATE_URL)&&parse_url(config('app.url'),PHP_URL_SCHEME)==='https',
            'APP_KEY must be configured'=>is_string(config('app.key'))&&config('app.key')!=='',
            'SESSION_DRIVER must be database'=>config('session.driver')==='database',
            'SESSION_SECURE_COOKIE must be true'=>config('session.secure')===true,
            'SESSION_HTTP_ONLY must be true'=>config('session.http_only')===true,
            'SESSION_ENCRYPT must be true'=>config('session.encrypt')===true,
            'SESSION_SAME_SITE must be lax or strict'=>in_array(config('session.same_site'),['lax','strict'],true),
            'QUEUE_CONNECTION must be asynchronous'=>!in_array(config('queue.default'),['sync','null'],true),
            'MAIL_MAILER must use a real transport'=>!in_array(config('mail.default'),['log','array',null],true),
            'Email verification must be enforced'=>config('portal.require_verified_email')===true,
            'GD extension must be available'=>extension_loaded('gd'),
            'cURL extension must be available'=>extension_loaded('curl'),
            'MCP execution must remain disabled until live security review'=>!config('fluxmcp.execution_enabled'),
            'REST host allowlist must remain empty until live egress review'=>empty(config('fluxconnect.rest_hosts')),
            'MCP host allowlist must remain empty until live egress review'=>empty(config('fluxmcp.hosts')),
        ];
        return array_keys(array_filter($checks,fn($passed)=>!$passed));
    }
}
