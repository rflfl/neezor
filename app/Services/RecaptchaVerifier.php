<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class RecaptchaVerifier
{
    private const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    /**
     * Verify a reCAPTCHA v3 token against Google's siteverify endpoint.
     *
     * Fails open (returns true without calling Google) when no secret key is
     * configured, so environments that never set up reCAPTCHA keep working —
     * the honeypot and submit-timing checks still apply regardless.
     */
    public function verify(?string $token, string $expectedAction, ?string $remoteIp): bool
    {
        $secret = config('services.recaptcha.secret_key');

        if (! $secret) {
            return true;
        }

        if (! $token) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, [
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $remoteIp,
            ]);
        } catch (Throwable $e) {
            Log::channel('security')->warning('recaptcha_verification_request_failed', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        $result = $response->json() ?? [];
        $success = (bool) ($result['success'] ?? false);
        $action = $result['action'] ?? null;
        $score = (float) ($result['score'] ?? 0);
        $minScore = (float) config('services.recaptcha.min_score', 0.5);

        if (! $success || $action !== $expectedAction || $score < $minScore) {
            Log::channel('security')->info('recaptcha_verification_rejected', [
                'success' => $success,
                'action' => $action,
                'score' => $score,
                'min_score' => $minScore,
                'errors' => $result['error-codes'] ?? [],
            ]);

            return false;
        }

        return true;
    }
}
