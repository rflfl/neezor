<?php

namespace App\Http\Middleware;

use App\Services\Billing\BillingSettingsRepository;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class AsaasWebhookAuth
{
    private const TOKEN_CACHE_KEY = 'asaas.webhook_access_token';

    public function __construct(
        private readonly BillingSettingsRepository $settings,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $headerToken = (string) $request->header('asaas-access-token', '');

        $setting = $this->settings->get();
        $settingToken = $setting->webhook_access_token;

        $configuredToken = (string) (
            Cache::get(self::TOKEN_CACHE_KEY)
            ?: ($settingToken !== '' ? $settingToken : null)
            ?: config('billing.asaas.webhook_access_token')
            ?? ''
        );

        $isValid = $headerToken !== '' && $configuredToken !== ''
            && hash_equals($configuredToken, $headerToken);

        if (! $isValid) {
            Log::warning('[asaas.webhook] Auth failed', [
                'ip' => $request->ip(),
                'has_header' => $headerToken !== '',
                'has_config' => $configuredToken !== '',
            ]);

            return response()->json(['error' => 'unauthorized'], 401);
        }

        return $next($request);
    }
}
