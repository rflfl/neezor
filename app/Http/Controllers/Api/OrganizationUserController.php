<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateOrganizationUserRoleRequest;
use App\Models\Organization;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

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

    public function update(UpdateOrganizationUserRoleRequest $request, User $user): JsonResponse
    {
        $actor = $request->user();
        $organization = TenantManager::getCurrentTenant();

        abort_if(! $organization || ! $actor->isAdmin($organization->id), 403);
        abort_unless($user->belongsToOrganization($organization->id), 404);

        $newRole = $request->validated('role');

        if ($newRole !== 'admin' && ! $this->organizationHasOtherAdmin($organization, $user)) {
            abort(422, 'A organização precisa de pelo menos um administrador.');
        }

        $user->organizations()->updateExistingPivot($organization->id, ['role' => $newRole]);

        return response()->json(['id' => $user->id, 'role' => $newRole]);
    }

    public function destroy(Request $request, User $user): Response
    {
        $actor = $request->user();
        $organization = TenantManager::getCurrentTenant();

        abort_if(! $organization || ! $actor->isAdmin($organization->id), 403);
        abort_unless($user->belongsToOrganization($organization->id), 404);

        if ($user->isAdmin($organization->id) && ! $this->organizationHasOtherAdmin($organization, $user)) {
            abort(422, 'A organização precisa de pelo menos um administrador.');
        }

        $user->organizations()->detach($organization->id);

        if ($user->current_organization_id === $organization->id) {
            $fallbackOrganizationId = $user->organizations()
                ->where('organizations.id', '!=', $organization->id)
                ->first()?->id;

            $user->update(['current_organization_id' => $fallbackOrganizationId]);
        }

        return response()->noContent();
    }

    private function organizationHasOtherAdmin(Organization $organization, User $excludingUser): bool
    {
        return $organization->users()
            ->wherePivot('role', 'admin')
            ->where('users.id', '!=', $excludingUser->id)
            ->exists();
    }
}
