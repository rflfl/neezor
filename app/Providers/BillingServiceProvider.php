<?php

namespace App\Providers;

use App\Services\Asaas\AsaasClient;
use App\Services\Billing\BillingProvider;
use App\Services\Billing\BillingProviderResolver;
use App\Services\Billing\BillingSettingsRepository;
use Illuminate\Support\ServiceProvider;

class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BillingSettingsRepository::class);

        $this->app->singleton(BillingProvider::class, function () {
            return BillingProviderResolver::default();
        });

        $this->app->singleton(AsaasClient::class, function () {
            return AsaasClient::fromConfig();
        });
    }
}
