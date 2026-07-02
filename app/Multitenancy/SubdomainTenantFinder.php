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

            if (! in_array($subdomain, OrganizationSlugService::RESERVED_SLUGS, true)) {
                return Organization::where('slug', $subdomain)
                    ->whereIn('status', ['active', 'trial'])
                    ->first();
            }
        }

        return null;
    }
}
