<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    private static bool $warnedUnknownScheme = false;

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

        // No *.asaas.com allowance: the browser never loads Asaas scripts or
        // connects to Asaas directly — card/subscribe data goes through our
        // own backend (see CardResumeNotSupportedException / STATE.md B-001).
        $recaptchaEnabled = (bool) config('services.recaptcha.site_key');
        $recaptchaOrigins = ' https://www.google.com https://www.gstatic.com';

        // Microsoft Clarity (heatmaps/session recordings) only loads client-side
        // after the user opts in via the cookie consent banner (useCookieConsent),
        // but the CSP still needs to allow its origins whenever a project id is
        // configured, otherwise the script load and beacon calls are blocked.
        $clarityEnabled = (bool) config('services.clarity.project_id');
        $clarityOrigins = ' https://www.clarity.ms https://*.clarity.ms';

        $scriptSrc = "'self' 'unsafe-inline' 'unsafe-eval' https://static.cloudflareinsights.com"
            .($isDev ? ' '.$viteHost : '')
            .($recaptchaEnabled ? $recaptchaOrigins : '')
            .($clarityEnabled ? $clarityOrigins : '');
        $connectSrc = "'self' https://static.cloudflareinsights.com"
            .($isDev ? ' '.$viteWsHost.' '.$viteHost : '')
            .($recaptchaEnabled ? ' https://www.google.com' : '')
            .($clarityEnabled ? $clarityOrigins : '');
        // reCAPTCHA v3 renders its badge/challenge in an iframe from google.com;
        // without an explicit frame-src it falls back to default-src 'self' and
        // the widget silently fails to load.
        $frameSrc = $recaptchaEnabled ? "frame-src https://www.google.com; " : '';

        $csp = "default-src 'self'; "
             ."script-src {$scriptSrc}; "
             ."style-src 'self' 'unsafe-inline' https://fonts.bunny.net; "
             ."font-src 'self' https://fonts.bunny.net; "
             ."img-src 'self' data: https:; "
             ."connect-src {$connectSrc}; "
             ."{$frameSrc}"
             ."worker-src 'self' blob:; "
             ."frame-ancestors 'none'; "
             ."base-uri 'self'; "
             ."form-action 'self'";

        $response->headers->set('Content-Security-Policy', $csp);

        $response->headers->remove('X-Powered-By');

        return $response;
    }

    /**
     * Derive the WebSocket host from a `VITE_DEV_HOST` value.
     *
     * Handles http, https, ws, wss, and empty string (falls back to
     * the documented default). Unrecognized schemes produce a warning
     * logged once per process lifetime.
     */
    private function deriveWebSocketHost(string $viteHost): string
    {
        if ($viteHost === '') {
            $viteHost = 'http://127.0.0.1:5173';
        }

        $scheme = parse_url($viteHost, PHP_URL_SCHEME);

        return match ($scheme) {
            'https' => preg_replace('/^https:/', 'wss:', $viteHost),
            'http' => preg_replace('/^http:/', 'ws:', $viteHost),
            'ws', 'wss' => $viteHost,
            default => $this->warnUnknownScheme($viteHost),
        };
    }

    private function warnUnknownScheme(string $viteHost): string
    {
        if (self::$warnedUnknownScheme) {
            return $viteHost;
        }
        self::$warnedUnknownScheme = true;

        Log::warning('[security-headers] VITE_DEV_HOST has no recognized scheme; WebSocket CSP entry will be invalid', [
            'vite_host' => $viteHost,
        ]);

        return $viteHost;
    }
}
