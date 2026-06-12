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

            // Ignora subdomínios reservados (www, app, api, admin, mail, ...).
            // A lista vive em OrganizationSlugService::RESERVED_SLUGS para
            // ser uma única fonte de verdade entre finder, validação de
            // cadastro e regras de geração de slug.
            if (! in_array($subdomain, OrganizationSlugService::RESERVED_SLUGS, true)) {
                return Organization::where('slug', $subdomain)
                    ->where('status', 'active')
                    ->first();
            }
        }

        return null;
    }
}
