<?php

namespace App\Multitenancy;

use App\Models\Organization;
use Illuminate\Http\Request;

class UserCurrentOrganizationFinder implements TenantFinder
{
    public function find(Request $request): ?Organization
    {
        $user = $request->user();
        
        if ($user && $user->current_organization_id) {
            return Organization::where('id', $user->current_organization_id)
                ->where('status', 'active')
                ->first();
        }
        
        return null;
    }
}
