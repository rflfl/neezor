<?php

namespace App\Services\Billing;

use App\Models\BillingSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class BillingSettingsRepository
{
    private const CACHE_KEY = 'billing_settings.singleton';

    private const TOKEN_CACHE_KEY = 'asaas.webhook_access_token';

    private const CACHE_TTL_SECONDS = 60;

    public function get(): BillingSetting
    {
        $cached = Cache::get(self::CACHE_KEY);

        if ($cached instanceof BillingSetting) {
            return $cached;
        }

        $setting = DB::transaction(function () {
            return BillingSetting::query()
                ->lockForUpdate()
                ->firstOrCreate(
                    ['id' => 1],
                    [
                        'sandbox' => true,
                        'api_key' => '',
                        'webhook_access_token' => '',
                    ],
                );
        });

        Cache::put(self::CACHE_KEY, $setting, self::CACHE_TTL_SECONDS);

        if ($setting->webhook_access_token !== '') {
            Cache::put(self::TOKEN_CACHE_KEY, $setting->webhook_access_token, self::CACHE_TTL_SECONDS);
        }

        return $setting;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::TOKEN_CACHE_KEY);
    }
}
