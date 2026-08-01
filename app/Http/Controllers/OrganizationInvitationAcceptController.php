<?php

namespace App\Http\Controllers;

use App\Actions\Fortify\PasswordValidationRules;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

class OrganizationInvitationAcceptController extends Controller
{
    use PasswordValidationRules;

    public function show(Request $request, string $token)
    {
        $invitation = $this->findValidInvitation($token);

        if (! $invitation) {
            abort(404);
        }

        $emailHasAccount = User::where('email', $invitation->email)->exists();
        $viewerMatches = $request->user() && $request->user()->email === $invitation->email;

        if ($emailHasAccount && ! $viewerMatches) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return Inertia::render('Invitations/Accept', [
            'token' => $token,
            'organization' => ['name' => $invitation->organization->name],
            'email' => $invitation->email,
            'role' => $invitation->role,
            'email_has_account' => $emailHasAccount,
            'viewer_matches' => $viewerMatches,
        ]);
    }

    public function accept(Request $request, string $token)
    {
        $invitation = $this->findValidInvitation($token);

        if (! $invitation) {
            abort(404);
        }

        $emailHasAccount = User::where('email', $invitation->email)->exists();
        $viewerMatches = $request->user() && $request->user()->email === $invitation->email;

        if ($emailHasAccount && ! $viewerMatches) {
            abort(409, 'Esse e-mail já tem uma conta. Entre com ela antes de aceitar o convite.');
        }

        if (! $emailHasAccount) {
            Validator::make($request->all(), [
                'name' => ['required', 'string', 'max:255'],
                'password' => $this->passwordRules(),
            ])->validate();
        }

        $consumed = DB::transaction(function () use ($invitation) {
            $fresh = OrganizationInvitation::withoutGlobalScope('organization')
                ->where('id', $invitation->id)
                ->lockForUpdate()
                ->first();

            if ($fresh === null || $fresh->accepted_at !== null || $fresh->revoked_at !== null || $fresh->expires_at <= now()) {
                return null;
            }

            $fresh->update(['accepted_at' => now()]);

            return $fresh;
        });

        if ($consumed === null) {
            abort(403, 'Este convite já foi utilizado, revogado ou expirou.');
        }

        $user = $emailHasAccount
            ? $request->user()
            : User::create([
                'name' => $request->string('name'),
                'email' => $consumed->email,
                'password' => Hash::make($request->string('password')),
            ]);

        $user->organizations()->attach($consumed->organization_id, ['role' => $consumed->role]);
        $user->update(['current_organization_id' => $consumed->organization_id]);

        if (! $emailHasAccount) {
            Auth::login($user);
        }

        return response()->json(['organization_id' => $consumed->organization_id], 201);
    }

    private function findValidInvitation(string $token): ?OrganizationInvitation
    {
        // Not tenant-scoped by design: a guest opening this link has no tenant context, and the
        // invitation being looked up belongs to whichever organization issued it, not to
        // whatever tenant might be set in this PHP process's TenantManager (e.g. leftover state
        // from an unrelated authenticated request in the same request lifecycle/test run).
        return OrganizationInvitation::withoutGlobalScope('organization')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();
    }
}
