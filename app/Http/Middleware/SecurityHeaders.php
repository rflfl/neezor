<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('X-XSS-Protection', '1; mode=block');

        if (! app()->environment('production')) {
            $response->headers->remove('Strict-Transport-Security');
        } else {
            $response->headers->set('Strict-Transport-Security', 'max-age=63072000; includeSubDomains');
        }

        $viteHost = env('VITE_DEV_HOST', 'http://127.0.0.1:5173');
        $viteWsHost = $this->deriveWebSocketHost($viteHost);
        $isDev = ! app()->environment('production');

        $scriptSrc = "'self' 'unsafe-inline' 'unsafe-eval' https://static.cloudflareinsights.com"
            .($isDev ? ' '.$viteHost : '');
        $connectSrc = "'self' https://static.cloudflareinsights.com"
            .($isDev ? ' '.$viteWsHost.' '.$viteHost : '');

        $csp = "default-src 'self'; "
             ."script-src {$scriptSrc}; "
             ."style-src 'self' 'unsafe-inline' https://fonts.bunny.net; "
             ."font-src 'self' https://fonts.bunny.net; "
             ."img-src 'self' data: https:; "
             ."connect-src {$connectSrc}; "
             ."frame-ancestors 'none'; "
             ."base-uri 'self'; "
             ."form-action 'self'";

        $response->headers->set('Content-Security-Policy', $csp);

        $response->headers->remove('X-Powered-By');

        return $response;
    }

    /**
     * Derive the WebSocket host from an HTTP/HTTPS `VITE_DEV_HOST` value.
     *
     * Uses `parse_url` to detect the scheme explicitly so the conversion
     * works for all valid input shapes (http, https, protocol-relative,
     * no-scheme). A regex fallback handles the common case without
     * requiring `parse_url`'s `PHP_URL_SCHEME` extraction.
     *
     * Invalid / unrecognized shapes (e.g. `127.0.0.1:5173` with no
     * scheme, `//127.0.0.1:5173` protocol-relative) produce a warning
     * log so the misconfiguration is observable, and the value is
     * passed through unchanged — the CSP entry will be silently
     * ignored by the browser, but the operator can see the warning.
     */
    private function deriveWebSocketHost(string $viteHost): string
    {
        $scheme = parse_url($viteHost, PHP_URL_SCHEME);

        return match ($scheme) {
            'https' => preg_replace('/^https:/', 'wss:', $viteHost),
            'http' => preg_replace('/^http:/', 'ws:', $viteHost),
            default => $this->warnUnknownScheme($viteHost),
        };
    }

    private function warnUnknownScheme(string $viteHost): string
    {
        Log::warning('[security-headers] VITE_DEV_HOST has no recognized scheme; WebSocket CSP entry will be invalid', [
            'vite_host' => $viteHost,
        ]);

        return $viteHost;
    }
}
