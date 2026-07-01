<?php

namespace App\Services\Billing;

use App\Models\BillingSetting;
use Illuminate\Support\Facades\Cache;

final class BillingSettingsRepository
{
    private const CACHE_KEY = 'billing_settings.singleton';

    private const CACHE_TTL_SECONDS = 60;

    public function get(): BillingSetting
    {
        $cached = Cache::get(self::CACHE_KEY);

        if ($cached instanceof BillingSetting) {
            return $cached;
        }

        $setting = BillingSetting::find(1);

        if (! $setting) {
            $setting = BillingSetting::create([
                'sandbox' => true,
                'api_key' => '',
                'webhook_access_token' => '',
            ]);
        }

        Cache::put(self::CACHE_KEY, $setting, self::CACHE_TTL_SECONDS);

        return $setting;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
