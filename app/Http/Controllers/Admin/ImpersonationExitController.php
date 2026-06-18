<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AuditLogger;
use App\Services\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ImpersonationExitController extends Controller
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    public function exit(Request $request)
    {
        $impersonation = session('impersonation');

        if (! $impersonation) {
            abort(403, 'Not currently impersonating.');
        }

        // Resolve the real actor (the super-admin who started the
        // impersonation) BEFORE we tear down the auth/tenant state. After
        // `auth()->logout()` the auth user is gone; after the session
        // forget, the impersonation payload is gone too.
        $actor = \App\Models\User::find($impersonation['actor_id']);

        // Side-effects first (auth, tenant, session) — these are not
        // transactional. A failure in the audit insert must not roll back
        // the impersonation teardown because the teardown is the user's
        // recovery path.
        auth()->logout();

        TenantManager::clearCurrentTenant();

        session()->forget('impersonation');

        // Best-effort audit. A failure here is logged for later
        // reconciliation; the user is no longer impersonating.
        try {
            $this->auditLogger->log(
                $actor,
                'user.impersonate.end',
                null,
                [
                    'actor_id' => $impersonation['actor_id'],
                    'target_user_id' => $impersonation['target_user_id'],
                    'organization_id' => $impersonation['organization_id'],
                    'started_at' => $impersonation['started_at'],
                    'ended_at' => now()->toIso8601String(),
                ]
            );
        } catch (\Throwable $e) {
            Log::error('impersonation_audit_failed_on_end', [
                'actor_id' => $impersonation['actor_id'] ?? null,
                'target_user_id' => $impersonation['target_user_id'] ?? null,
                'organization_id' => $impersonation['organization_id'] ?? null,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect('/admin/users');
    }
}
