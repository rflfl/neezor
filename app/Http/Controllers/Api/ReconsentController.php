<?php

namespace App\Http\Controllers\Api;

use App\Services\LegalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReconsentController
{
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        LegalService::recordConsent($user, null, $request);

        return response()->json(['success' => true]);
    }
}
