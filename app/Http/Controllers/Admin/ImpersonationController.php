<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\ImpersonationMagicLink;
use App\Models\ImpersonationToken;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class ImpersonationController extends Controller
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    public function start(Request $request, User $user): JsonResponse
    {
        Gate::authorize('access-admin');

        if ($user->isSuperAdmin()) {
            abort(422, 'Cannot impersonate another super-admin.');
        }

        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:250',
            'send_by_email' => 'boolean',
        ]);

        $organization = $user->organizations()->first();

        if (! $organization) {
            abort(422, 'Target user has no organization.');
        }

        $plaintext = Str::random(64);
        $expiresAt = now()->addMinutes(15);

        DB::transaction(function () use ($plaintext, $expiresAt, $user, $organization, $validated) {
            $actor = AuditLogger::superAdminActor();

            ImpersonationToken::create([
                'token_hash' => hash('sha256', $plaintext),
                'actor_id' => $actor?->id,
                'target_user_id' => $user->id,
                'organization_id' => $organization->id,
                'reason' => $validated['reason'],
                'expires_at' => $expiresAt,
            ]);

            $this->auditLogger->log(
                $actor,
                'user.impersonate.issue',
                $user,
                [
                    'reason' => $validated['reason'],
                    'organization_id' => $organization->id,
                    'expires_at' => $expiresAt->toIso8601String(),
                ]
            );
        });

        $url = URL::temporarySignedRoute(
            'admin.impersonation.consume',
            $expiresAt,
            ['token' => $plaintext]
        );

        if (! empty($validated['send_by_email'])) {
            Mail::to($request->user())->queue(
                new ImpersonationMagicLink(
                    url: $url,
                    targetUser: $user,
                    organization: $organization,
                    reason: $validated['reason'],
                    expiresAt: $expiresAt,
                )
            );
        }

        return response()->json([
            'url' => $url,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);
    }

    public function consume(string $token)
    {
        $tokenHash = hash('sha256', $token);

        $impersonationToken = ImpersonationToken::where('token_hash', $tokenHash)->first();

        if (! $impersonationToken) {
            $this->auditLogger->log(
                AuditLogger::superAdminActor(),
                'user.impersonate.failed',
                null,
                ['reason' => 'token_not_found']
            );
            abort(403, 'Invalid impersonation token.');
        }

        if ($impersonationToken->used_at !== null) {
            $this->auditLogger->log(
                AuditLogger::superAdminActor(),
                'user.impersonate.failed',
                null,
                ['reason' => 'token_already_used', 'token_id' => $impersonationToken->id]
            );
            abort(403, 'This impersonation link has already been used.');
        }

        if ($impersonationToken->revoked_at !== null) {
            $this->auditLogger->log(
                AuditLogger::superAdminActor(),
                'user.impersonate.failed',
                null,
                ['reason' => 'token_revoked', 'token_id' => $impersonationToken->id]
            );
            abort(403, 'This impersonation link has been revoked.');
        }

        if ($impersonationToken->expires_at <= now()) {
            $this->auditLogger->log(
                AuditLogger::superAdminActor(),
                'user.impersonate.failed',
                null,
                ['reason' => 'token_expired', 'token_id' => $impersonationToken->id]
            );
            abort(403, 'This impersonation link has expired.');
        }

        $actor = User::find($impersonationToken->actor_id);
        if (! $actor || ! $actor->isSuperAdmin()) {
            $this->auditLogger->log(
                null,
                'user.impersonate.failed',
                null,
                ['reason' => 'actor_not_super_admin', 'actor_id' => $impersonationToken->actor_id]
            );
            abort(403, 'The admin who issued this token is no longer authorized.');
        }

        $targetUser = $impersonationToken->targetUser;
        if (! $targetUser || $targetUser->isSuperAdmin()) {
            $this->auditLogger->log(
                $actor,
                'user.impersonate.failed',
                null,
                ['reason' => 'target_is_super_admin', 'target_user_id' => $impersonationToken->target_user_id]
            );
            abort(422, 'Cannot impersonate a super-admin.');
        }

        // Phase 1: persist the consumption atomically. The DB transaction
        // only flips `used_at`; auth, tenant, session, and audit are
        // applied in subsequent phases so a failure in one phase does not
        // silently revert the others.
        $consumedToken = DB::transaction(function () use ($impersonationToken) {
            $freshToken = ImpersonationToken::where('id', $impersonationToken->id)
                ->lockForUpdate()
                ->first();

            if ($freshToken === null || $freshToken->used_at !== null) {
                return null;
            }

            $freshToken->update(['used_at' => now()]);

            return $freshToken;
        });

        if ($consumedToken === null) {
            abort(403, 'This impersonation link has already been used.');
        }

        // Phase 2: side effects (auth, tenant, session). These are not
        // transactional — if any throws, the token is already marked used
        // and the audit log will be the best-effort signal.
        $organization = $consumedToken->organization;

        TenantManager::setCurrentTenant($organization);

        session([
            'impersonation' => [
                'actor_id' => $consumedToken->actor_id,
                'target_user_id' => $targetUser->id,
                'organization_id' => $organization->id,
                'reason' => $consumedToken->reason,
                'started_at' => now()->toIso8601String(),
            ],
        ]);

        auth()->login($targetUser);

        // Phase 3: best-effort audit. A failure here does not roll back
        // the impersonation; the error is logged for later reconciliation.
        try {
            $this->auditLogger->log(
                $actor,
                'user.impersonate.start',
                $targetUser,
                [
                    'actor_id' => $consumedToken->actor_id,
                    'organization_id' => $organization->id,
                    'reason' => $consumedToken->reason,
                    'started_at' => now()->toIso8601String(),
                ]
            );
        } catch (\Throwable $e) {
            Log::error('impersonation_audit_failed_on_start', [
                'actor_id' => $actor?->id,
                'target_user_id' => $targetUser->id,
                'organization_id' => $organization->id,
                'token_id' => $consumedToken->id,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect('/dashboard');
    }
}
