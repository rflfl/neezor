<?php

namespace App\Services\Billing;

use App\Models\Organization;
use App\Models\Subscription;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

final class BillingProviderResolver
{
    public const CACHE_TTL_SECONDS = 60;

    public const CACHE_KEY_PREFIX = 'billing.provider.';

    /**
     * Return the BillingProvider that serves the given organization.
     *
     * Reads `subscriptions.provider` for the org's most recent subscription,
     * maps the string to an FQCN via `config('billing.drivers')`, and resolves
     * the class through the container. The result is cached for
     * {@see self::CACHE_TTL_SECONDS} seconds per organization.
     */
    public static function for(Organization $organization): BillingProvider
    {
        $provider = Cache::remember(
            self::cacheKey($organization),
            self::CACHE_TTL_SECONDS,
            fn () => self::resolveFresh($organization),
        );

        // Invalidate cached implementations from before manual billing was disabled.
        if ($provider->driver() === 'manual') {
            self::forget($organization);

            return self::resolveFresh($organization);
        }

        return $provider;
    }

    /**
     * Invalidate the cached provider resolution for the given organization.
     *
     * Callers MUST invoke this whenever a code path writes a new value to
     * `subscriptions.provider` (e.g. `startTrial`, `changePlan`, an admin
     * migration). Until the TTL expires, `for()` would otherwise return the
     * stale implementation.
     */
    public static function forget(Organization $organization): void
    {
        Cache::forget(self::cacheKey($organization));
    }

    /**
     * Return the config-default BillingProvider without consulting the DB.
     *
     * Used by the global `BillingServiceProvider` singleton binding for call
     * sites that do not have an organization in scope (e.g. the
     * `BillingController` constructor, the `CreateNewUser` action before the
     * organization exists). For per-org resolution use {@see self::for()}.
     */
    public static function default(): BillingProvider
    {
        $driver = (string) config('billing.default', 'asaas');

        return self::makeFromDriver($driver);
    }

    /**
     * Resolve the provider by reading the org's latest subscription.
     *
     * If the org has no subscription yet (e.g. a brand-new signup that has
     * not yet written the `Subscription` row), fall back to
     * `config('billing.default_signup_provider', 'asaas')`.
     * Legacy manual records resolve to Asaas without creating remote charges.
     */
    public static function resolveFresh(Organization $organization): BillingProvider
    {
        $provider = Subscription::query()
            ->where('organization_id', $organization->id)
            ->latest('id')
            ->value('provider');

        if ($provider === null || $provider === '') {
            $provider = (string) config('billing.default_signup_provider', 'asaas');
        }

        return self::makeFromDriver($provider);
    }

    private static function makeFromDriver(string $driver): BillingProvider
    {
        // Compatibility for legacy rows/configuration; never resolve the manual driver.
        if ($driver === 'manual') {
            $driver = 'asaas';
        }

        $map = (array) config('billing.drivers', []);

        $fqcn = $map[$driver] ?? null;

        if (! is_string($fqcn) || $fqcn === '') {
            throw new InvalidArgumentException(sprintf(
                'Unknown billing driver [%s]. Configure it in config/billing.php under "drivers".',
                $driver,
            ));
        }

        $instance = app($fqcn);

        if (! $instance instanceof BillingProvider) {
            throw new InvalidArgumentException(sprintf(
                'Resolved billing driver [%s] as [%s] does not implement %s.',
                $driver,
                $fqcn,
                BillingProvider::class,
            ));
        }

        return $instance;
    }

    private static function cacheKey(Organization $organization): string
    {
        return self::CACHE_KEY_PREFIX.$organization->id;
    }
}
