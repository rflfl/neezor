<?php

namespace App\Services;

use App\Models\ConsentLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LegalService
{
    public static function recordConsent(User $user, ?int $organizationId, Request $request): void
    {
        $termsVersion = ConfigService::currentTermsVersion();
        $policyVersion = ConfigService::currentPolicyVersion();

        foreach (['terms' => $termsVersion, 'policy' => $policyVersion] as $type => $version) {
            ConsentLog::create([
                'user_id' => $user->id,
                'organization_id' => $organizationId,
                'consent_type' => $type,
                'version' => $version,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'accepted_at' => now(),
            ]);
        }

        Log::info('consent.recorded', [
            'user_id' => $user->id,
            'terms_version' => $termsVersion,
            'policy_version' => $policyVersion,
        ]);
    }

    public static function latestConsent(User $user, string $type): ?ConsentLog
    {
        return ConsentLog::where('user_id', $user->id)
            ->where('consent_type', $type)
            ->orderByDesc('accepted_at')
            ->first();
    }

    public static function userNeedsReconsent(User $user): bool
    {
        $latestTerms = self::latestConsent($user, 'terms');
        if (!$latestTerms) {
            return true;
        }

        return $latestTerms->version !== ConfigService::currentTermsVersion();
    }

    public static function currentTermsVersion(): string
    {
        return ConfigService::currentTermsVersion();
    }

    public static function currentPolicyVersion(): string
    {
        return ConfigService::currentPolicyVersion();
    }
}
