<?php

namespace App\Services\Billing;

use App\Models\BillingSetting;

final class BillingSettingsRepository
{
    public function get(): BillingSetting
    {
        $setting = BillingSetting::find(1);

        if (! $setting) {
            $setting = BillingSetting::create(['sandbox' => true]);
        }

        return $setting;
    }
}
