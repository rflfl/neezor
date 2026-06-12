<?php

namespace App\Http\Middleware;

use App\Services\LegalService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class EnsureReconsentMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($request->routeIs('consent-required') || $request->routeIs('consent.reconsent') || $request->routeIs('my-data.*')) {
            return $next($request);
        }

        $isApiRoute = $request->is('api/*');

        if ($isApiRoute) {
            if ($this->isBlockedForApi($user)) {
                return response()->json(['message' => 'Consent required'], 403);
            }

            return $next($request);
        }

        if ($this->isBlockedForWeb($user)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Consent required'], 403);
            }

            return redirect()->route('consent-required');
        }

        return $next($request);
    }

    private function isBlockedForWeb($user): bool
    {
        return Cache::remember("reconsent_blocked_web:{$user->id}", 60, function () use ($user) {
            if (! LegalService::userNeedsReconsent($user)) {
                return false;
            }

            $latestTerms = LegalService::latestConsent($user, 'terms');
            if (! $latestTerms) {
                return false;
            }

            $deadline = $latestTerms->accepted_at->addDays(7);

            return now()->greaterThan($deadline);
        });
    }

    private function isBlockedForApi($user): bool
    {
        return Cache::remember("reconsent_blocked_api:{$user->id}", 60, function () use ($user) {
            if (! LegalService::userNeedsReconsent($user)) {
                return false;
            }

            $latestTerms = LegalService::latestConsent($user, 'terms');
            if (! $latestTerms) {
                return false;
            }

            $deadline = $latestTerms->accepted_at->addDays(7);

            return now()->greaterThan($deadline);
        });
    }
}
