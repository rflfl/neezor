<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationSwitchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => ['required', 'integer'],
        ]);

        $user = $request->user();

        abort_unless($user->belongsToOrganization($validated['organization_id']), 403);

        $user->update(['current_organization_id' => $validated['organization_id']]);

        return response()->json(['current_organization_id' => $validated['organization_id']]);
    }
}
