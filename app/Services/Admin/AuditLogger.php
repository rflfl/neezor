<?php

namespace App\Services\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Session;

class AuditLogger
{
    public function log(
        ?User $actor,
        string $action,
        ?Model $target = null,
        array $metadata = [],
    ): AuditLog {
        return AuditLog::create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'target_type' => $target ? get_class($target) : null,
            'target_id' => $target?->getKey(),
            'ip' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
            'metadata' => $metadata,
        ]);
    }

    /**
     * Resolve the real actor for an admin audit log entry.
     *
     * When a super-admin is currently impersonating a user, the auth context
     * has already been switched via `auth()->login($targetUser)`, so reading
     * `auth()->user()` would misattribute admin actions to the target user.
     * The super-admin's identity is preserved in the impersonation session
     * payload under `impersonation.actor_id`; this helper reads it first and
     * falls back to the auth user otherwise.
     */
    public static function superAdminActor(): ?User
    {
        $impersonation = Session::get('impersonation');

        if (is_array($impersonation) && ! empty($impersonation['actor_id'])) {
            $actor = User::find($impersonation['actor_id']);

            if ($actor) {
                return $actor;
            }
        }

        return auth()->user();
    }
}
