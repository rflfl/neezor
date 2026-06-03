<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Strict-Transport-Security', 'max-age=63072000; includeSubDomains');

        $csp = "default-src 'self'; "
             . "script-src 'self' 'unsafe-inline' https://static.cloudflareinsights.com; "
             . "style-src 'self' 'unsafe-inline' https://fonts.bunny.net; "
             . "font-src 'self' https://fonts.bunny.net; "
             . "img-src 'self' data: https:; "
             . "connect-src 'self' https://static.cloudflareinsights.com; "
             . "frame-ancestors 'none'; "
             . "base-uri 'self'; "
             . "form-action 'self'";

        $response->headers->set('Content-Security-Policy', $csp);

        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
