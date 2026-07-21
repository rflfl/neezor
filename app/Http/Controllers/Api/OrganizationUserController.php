<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;

class OrganizationUserController extends Controller
{
    public function index(): JsonResponse
    {
        $organization = TenantManager::getCurrentTenant();

        $users = $organization->users()
            ->orderBy('name')
            ->get()
            ->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->pivot->role,
            ]);

        return response()->json($users);
    }
}
