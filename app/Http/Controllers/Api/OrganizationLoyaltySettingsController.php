<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateLoyaltySettingsRequest;
use App\Services\TenantManager;

class OrganizationLoyaltySettingsController extends Controller
{
    public function show()
    {
        $organization = TenantManager::getCurrentTenant();

        return response()->json([
            'enabled' => (bool) $organization->loyalty_enabled,
            'points_per_currency_unit' => (float) $organization->loyalty_points_per_currency_unit,
        ]);
    }

    public function update(UpdateLoyaltySettingsRequest $request)
    {
        $user = $request->user();
        $organization = TenantManager::getCurrentTenant();

        abort_if(! $organization || ! $user->isAdmin($organization->id), 403);

        $validated = $request->validated();

        $organization->update([
            'loyalty_enabled' => $validated['enabled'],
            'loyalty_points_per_currency_unit' => $validated['points_per_currency_unit'],
        ]);

        return response()->json([
            'enabled' => (bool) $organization->loyalty_enabled,
            'points_per_currency_unit' => (float) $organization->loyalty_points_per_currency_unit,
        ]);
    }
}
