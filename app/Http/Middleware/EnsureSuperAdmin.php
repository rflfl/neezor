<?php

namespace App\Http\Middleware;

use App\Services\TenantManager;
use Closure;
use Illuminate\Http\Request;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user || ! $user->is_super_admin) {
            abort(403, 'Super-admin access required.');
        }

        TenantManager::clearCurrentTenant();

        return $next($request);
    }
}
