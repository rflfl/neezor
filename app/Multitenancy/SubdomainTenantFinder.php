<?php

namespace App\Multitenancy;

use App\Models\Organization;
use Illuminate\Http\Request;

class SubdomainTenantFinder implements TenantFinder
{
    public function find(Request $request): ?Organization
    {
        $host = $request->getHost();
        $parts = explode('.', $host);
        
        // Se for subdomínio (ex: salon.neezor.com.br)
        if (count($parts) >= 3) {
            $subdomain = $parts[0];
            
            // Ignora 'www' e subdomínios reservados
            if (!in_array($subdomain, ['www', 'app', 'api', 'admin'])) {
                return Organization::where('slug', $subdomain)
                    ->where('status', 'active')
                    ->first();
            }
        }
        
        return null;
    }
}
