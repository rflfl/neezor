<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UsePackageSessionRequest;
use App\Models\ServicePackagePurchase;
use App\Services\PackageService;
use Illuminate\Http\JsonResponse;

class UsePackageSessionController extends Controller
{
    public function use(UsePackageSessionRequest $request, ServicePackagePurchase $purchase): JsonResponse
    {
        $validated = $request->validated();

        if ($purchase->sessions_remaining <= 0) {
            return response()->json([
                'message' => 'Sem sessões disponíveis neste pacote',
            ], 422);
        }

        $usage = PackageService::useSession(
            $purchase,
            $validated['appointment_id'] ?? null,
            $validated['daily_entry_id'] ?? null
        );

        $purchase->refresh();

        return response()->json([
            'message' => 'Sessão utilizada com sucesso',
            'purchase' => [
                'id' => $purchase->id,
                'sessions_remaining' => $purchase->sessions_remaining,
            ],
            'usage' => $usage,
        ]);
    }
}