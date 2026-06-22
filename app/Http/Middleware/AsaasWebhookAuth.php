<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class AsaasWebhookAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $headerToken = (string) $request->header('asaas-access-token', '');

        $configuredToken = (string) config('billing.asaas.webhook_access_token', '');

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
