<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UsePackageSessionRequest;
use App\Models\Customer;
use App\Models\ServicePackagePurchase;
use App\Services\PackageService;
use Illuminate\Http\JsonResponse;

class UsePackageSessionController extends Controller
{
    public function use(UsePackageSessionRequest $request, Customer $customer): JsonResponse
    {
        $validated = $request->validated();

        $purchase = ServicePackagePurchase::where('id', $validated['purchase_id'])
            ->where('customer_id', $customer->id)
            ->firstOrFail();

        if ($purchase->sessions_remaining <= 0) {
            return response()->json([
                'message' => 'Sem sessões disponíveis neste pacote',
            ], 422);
        }

        try {
            $usage = PackageService::useSession(
                $purchase,
                $validated['appointment_id'] ?? null,
                $validated['daily_entry_id'] ?? null
            );

            $purchase->refresh()->load(['template', 'usages']);

            return response()->json([
                'message' => 'Sessão de pacote utilizada com sucesso',
                'usage_id' => $usage->id,
                'purchase' => [
                    'id' => $purchase->id,
                    'sessions_remaining' => $purchase->sessions_remaining,
                    'sessions_total' => $purchase->sessions_total,
                    'template_name' => $purchase->template->name ?? 'N/A',
                ],
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
