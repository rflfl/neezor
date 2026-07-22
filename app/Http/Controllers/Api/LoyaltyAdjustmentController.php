<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustLoyaltyPointsRequest;
use App\Models\Customer;
use App\Services\LoyaltyPointService;
use App\Services\TenantManager;

class LoyaltyAdjustmentController extends Controller
{
    public function __construct(private LoyaltyPointService $loyaltyService) {}

    public function store(AdjustLoyaltyPointsRequest $request, Customer $customer)
    {
        $this->authorize('view', $customer);

        $user = $request->user();
        $organizationId = TenantManager::getTenantId();

        abort_if(! $organizationId || ! $user->isAdmin($organizationId), 403);

        $validated = $request->validated();

        $this->loyaltyService->adjust(
            $customer,
            (int) $validated['points'],
            $validated['reason'],
            $user
        );

        return response()->json([
            'balance' => $this->loyaltyService->balanceFor($customer),
        ], 201);
    }
}
