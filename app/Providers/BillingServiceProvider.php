<?php

namespace App\Providers;

use App\Services\Asaas\AsaasClient;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\BillingProvider;
use App\Services\Billing\ManualBillingProvider;
use App\Services\Billing\StripeBillingProvider;
use Illuminate\Support\ServiceProvider;

class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BillingProvider::class, function ($app) {
            $default = config('billing.default', 'manual');
            $map = config('billing.drivers', [
                'manual' => ManualBillingProvider::class,
                'asaas' => AsaasBillingProvider::class,
                'stripe' => StripeBillingProvider::class,
            ]);

            $fqcn = $map[$default] ?? ManualBillingProvider::class;

            return $app->make($fqcn);
        });

        $this->app->singleton(AsaasClient::class, function () {
            return AsaasClient::fromConfig();
        });
    }
}
