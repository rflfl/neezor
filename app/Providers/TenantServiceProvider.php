<?php

namespace App\Providers;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\ServiceProvider;

class TenantServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->configureTrustedProxies();
    }

    /**
     * Configure trust for reverse proxies (e.g. Cloudflare).
     *
     * Honors the X-Forwarded-* headers that Cloudflare forwards so that
     * $request->getHost(), $request->ip(), $request->isSecure(), etc.
     * reflect the original client request rather than the proxy.
     *
     * Configurable via config/trustedproxies.php, which reads
     * TRUSTED_PROXIES and TRUSTED_PROXY_HEADERS from the environment.
     * Default is to trust all proxies ('*') and honor the standard
     * X-Forwarded-For / -Host / -Port / -Proto headers.
     */
    protected function configureTrustedProxies(): void
    {
        $proxies = config('trustedproxies.proxies');
        $headers = (int) config('trustedproxies.headers');

        if (! is_null($proxies)) {
            TrustProxies::at($proxies);
        }

        if ($headers > 0) {
            TrustProxies::withHeaders($headers);
        }
    }
}
