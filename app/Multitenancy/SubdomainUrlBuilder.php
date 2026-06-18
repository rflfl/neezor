<?php

namespace App\Multitenancy;

use App\Models\Organization;
use Illuminate\Http\Request;

class SubdomainUrlBuilder
{
    /**
     * Build the full URL for a tenant's subdomain (e.g.
     * "https://salao-da-esquina.neezor.app.br/dashboard"). Returns null
     * when the app is not configured for multi-tenant subdomains
     * (i.e. APP_PARENT_DOMAIN is empty) or when no tenant is available.
     */
    public function buildFor(?Organization $tenant, Request $request, string $path = '/dashboard'): ?string
    {
        $parentDomain = config('app.parent_domain');

        if (! $parentDomain || ! $tenant || ! $tenant->slug) {
            return null;
        }

        $scheme = $request->isSecure() ? 'https' : 'http';
        $path = '/'.ltrim($path, '/');

        return "{$scheme}://{$tenant->slug}.{$parentDomain}{$path}";
    }

    /**
     * Build the subdomain URL for the tenant currently set in
     * TenantManager. Convenience wrapper around buildFor().
     */
    public function buildForCurrent(Request $request, string $path = '/dashboard'): ?string
    {
        return $this->buildFor(\App\Services\TenantManager::getCurrentTenant(), $request, $path);
    }
}
