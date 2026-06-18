<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ForcePasswordResetRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('access-admin');

        $users = User::query()
            ->with('organizations')
            ->when($request->q, function ($q, $v) {
                $q->where(function ($q) use ($v) {
                    $q->where('name', 'like', "%{$v}%")
                        ->orWhere('email', 'like', "%{$v}%");
                });
            })
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
        ]);
    }

    public function show(User $user): Response
    {
        Gate::authorize('access-admin');

        $user->load('organizations');

        $recentActivity = AuditLog::where('target_type', User::class)
            ->where('target_id', $user->id)
            ->with('actor')
            ->latest('created_at')
            ->limit(20)
            ->get();

        return Inertia::render('Admin/Users/Show', [
            'user' => $user,
            'recent_activity' => $recentActivity,
        ]);
    }

    public function forcePasswordReset(User $user, ForcePasswordResetRequest $request): JsonResponse
    {
        Gate::authorize('access-admin');

        if ($user->isSuperAdmin()) {
            abort(403, 'Cannot reset a super-admin password.');
        }

        $validated = $request->validated();
        $reason = $validated['reason'];

        DB::transaction(function () use ($user, $reason) {
            $status = Password::broker()->sendResetLink(['email' => $user->email]);

            if ($status !== Password::RESET_LINK_SENT) {
                throw new \RuntimeException(__($status));
            }

            $this->auditLogger->log(
                AuditLogger::superAdminActor(),
                'user.force_password_reset',
                $user,
                ['reason' => $reason]
            );
        });

        return response()->json([
            'message' => 'Password reset link sent successfully.',
        ]);
    }
}
