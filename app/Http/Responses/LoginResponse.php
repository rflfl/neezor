<?php

namespace App\Http\Responses;

use App\Models\Organization;
use App\Multitenancy\SubdomainUrlBuilder;
use App\Services\TenantManager;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\RedirectResponse;

class LoginResponse implements LoginResponseContract
{
    public function __construct(
        protected SubdomainUrlBuilder $urlBuilder,
    ) {}

    /**
     * Build the post-login redirect. In multi-tenant subdomain mode
     * (APP_PARENT_DOMAIN set), send the user to "https://{slug}.{parent}"
     * so the browser switches to the tenant's own host. Otherwise
     * behave like the default Fortify response and use the intended
     * URL or config('fortify.home').
     *
     * Tenant resolution: the login route is not behind TenantMiddleware
     * (no subdomain context to read from yet), so we cannot rely on
     * TenantManager::getCurrentTenant() here. Instead we use the freshly
     * authenticated user — first the tenant from TenantManager (if a
     * subdomain already resolved it), then the user's
     * current_organization_id, then their first active organization.
     *
     * Response shape: explicitly return a 409 with X-Inertia-Location
     * for Inertia requests so the client performs a full window.location
     * navigation. This avoids any ambiguity with 302/303 status codes and
     * the asset-version handshake that would otherwise cause axios to
     * follow the 302 and land on a 200 from the login page when the
     * session cookie is not yet valid for the target subdomain.
     */
    public function toResponse($request)
    {
        $user = $request->user();

        if ($user && $user->isSuperAdmin()) {
            $url = '/admin';

            if ($request->header('X-Inertia')) {
                return response('', 409, ['X-Inertia-Location' => $url]);
            }

            return new RedirectResponse($url);
        }

        $url = $this->urlBuilder->buildFor(
            $this->resolveTenant($request),
            $request,
            $this->intendedPath($request)
        ) ?: $this->intendedPath($request);

        if ($request->header('X-Inertia')) {
            return response('', 409, ['X-Inertia-Location' => $url]);
        }

        return new RedirectResponse($url);
    }

    protected function resolveTenant(Request $request): ?Organization
    {
        $tenant = TenantManager::getCurrentTenant();

        if ($tenant) {
            return $tenant;
        }

        $user = $request->user();

        if (! $user) {
            return null;
        }

        if ($user->current_organization_id) {
            $current = Organization::where('id', $user->current_organization_id)
                ->whereIn('status', ['active', 'trial'])
                ->first();

            if ($current) {
                return $current;
            }
        }

        return $user->organizations()
            ->whereIn('organizations.status', ['active', 'trial'])
            ->first();
    }

    protected function intendedPath(Request $request): string
    {
        $intended = $request->session()->get('url.intended');

        if (is_string($intended) && $intended !== '') {
            $path = parse_url($intended, PHP_URL_PATH) ?: '/';
            $query = parse_url($intended, PHP_URL_QUERY);

            return $query ? "{$path}?{$query}" : $path;
        }

        return (string) config('fortify.home', '/dashboard');
    }
}
