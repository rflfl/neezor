<?php

namespace App\Multitenancy;

use App\Models\Organization;
use Illuminate\Http\Request;

class UserCurrentOrganizationFinder implements TenantFinder
{
    public function find(Request $request): ?Organization
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        $org = null;

        if ($user->current_organization_id) {
            $org = Organization::where('id', $user->current_organization_id)
                ->where('status', 'active')
                ->first();
        }

        if (! $org) {
            $org = $user->organizations()
                ->select('organizations.*')
                ->where('organizations.status', 'active')
                ->first();
        }

        return $org;
    }
}
