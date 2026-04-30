<?php

namespace App\Http\Middleware;

use App\Multitenancy\SubdomainTenantFinder;
use App\Multitenancy\UserCurrentOrganizationFinder;
use App\Services\TenantManager;
use Closure;
use Illuminate\Http\Request;

class TenantMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        // Tentativa 1: Extrair tenant do subdomain
        $finder = new SubdomainTenantFinder();
        $tenant = $finder->find($request);
        
        // Tentativa 2: Fallback para current_organization_id do usuário
        if (!$tenant) {
            $finder = new UserCurrentOrganizationFinder();
            $tenant = $finder->find($request);
        }
        
        if (!$tenant) {
            abort(403, 'Access denied. No organization context.');
        }

        TenantManager::setCurrentTenant($tenant);

        return $next($request);
    }
}
