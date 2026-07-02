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
                ->whereIn('status', ['active', 'trial'])
                ->first();
        }

        if (! $org) {
            $org = $user->organizations()
                ->select('organizations.*')
                ->whereIn('organizations.status', ['active', 'trial'])
                ->first();
        }

        return $org;
    }
}
