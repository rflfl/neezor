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
        return Cache::remember(
            self::cacheKey($organization),
            self::CACHE_TTL_SECONDS,
            fn () => self::resolveFresh($organization),
        );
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
        $driver = (string) config('billing.default', 'manual');

        return self::makeFromDriver($driver);
    }

    /**
     * Resolve the provider by reading the org's latest subscription.
     *
     * If the org has no subscription yet (e.g. a brand-new signup that has
     * not yet written the `Subscription` row), fall back to
     * `config('billing.default_signup_provider', 'manual')`. The
     * `manual` default is the safe choice in tests; production overrides it
     * via the `BILLING_DEFAULT_SIGNUP_PROVIDER` env key to `'asaas'`,
     * matching ADR-001's "Asaas for new signups" decision.
     */
    public static function resolveFresh(Organization $organization): BillingProvider
    {
        $provider = Subscription::query()
            ->where('organization_id', $organization->id)
            ->latest('id')
            ->value('provider');

        if ($provider === null || $provider === '') {
            $provider = (string) config('billing.default_signup_provider', 'manual');
        }

        return self::makeFromDriver($provider);
    }

    private static function makeFromDriver(string $driver): BillingProvider
    {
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
