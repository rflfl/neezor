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

        if (!$user) {
            return $next($request);
        }

        $cacheKey = "reconsent_blocked:{$user->id}";

        $isBlocked = Cache::remember($cacheKey, 300, function () use ($user) {
            if (!LegalService::userNeedsReconsent($user)) {
                return false;
            }

            $latestTerms = LegalService::latestConsent($user, 'terms');
            if (!$latestTerms) {
                return true;
            }

            $deadline = $latestTerms->accepted_at->addDays(7);
            return now()->greaterThan($deadline);
        });

        if ($isBlocked) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Consent required'], 403);
            }
            return redirect()->route('consent-required');
        }

        return $next($request);
    }
}