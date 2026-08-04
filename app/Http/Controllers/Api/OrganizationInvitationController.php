<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrganizationInvitationRequest;
use App\Mail\OrganizationInvitationMail;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class OrganizationInvitationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organization = TenantManager::getCurrentTenant();

        abort_if(! $organization || ! $request->user()->isAdmin($organization->id), 403);

        $invitations = OrganizationInvitation::whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->orderBy('created_at', 'desc')
            ->get(['id', 'email', 'role', 'created_at']);

        return response()->json($invitations);
    }

    public function store(StoreOrganizationInvitationRequest $request): JsonResponse
    {
        $organization = TenantManager::getCurrentTenant();
        $actor = $request->user();

        abort_if(! $organization || ! $actor->isAdmin($organization->id), 403);

        $validated = $request->validated();

        $alreadyMember = User::where('email', $validated['email'])
            ->whereHas('organizations', fn ($query) => $query->where('organizations.id', $organization->id))
            ->exists();

        abort_if($alreadyMember, 422, 'Este e-mail já pertence a um membro da organização.');

        OrganizationInvitation::where('email', $validated['email'])
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $plaintext = Str::random(64);
        $expiresAt = now()->addDays(7);

        $invitation = OrganizationInvitation::create([
            'email' => $validated['email'],
            'role' => $validated['role'],
            'invited_by' => $actor->id,
            'token_hash' => hash('sha256', $plaintext),
            'expires_at' => $expiresAt,
        ]);

        $url = URL::temporarySignedRoute('invitations.show', $expiresAt, ['token' => $plaintext]);

        Mail::to($validated['email'])->queue(new OrganizationInvitationMail(
            url: $url,
            organization: $organization,
            role: $validated['role'],
            invitedBy: $actor,
            expiresAt: $expiresAt,
        ));

        return response()->json($invitation, 201);
    }

    public function destroy(Request $request, OrganizationInvitation $invitation): JsonResponse
    {
        $organization = TenantManager::getCurrentTenant();

        abort_if(! $organization || ! $request->user()->isAdmin($organization->id), 403);
        abort_if($invitation->accepted_at !== null, 422, 'Este convite já foi aceito.');

        $invitation->update(['revoked_at' => now()]);

        return response()->json($invitation->fresh());
    }
}
