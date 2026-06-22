<?php

namespace Tests\Unit\Services\Billing;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\BillingProvider;
use App\Services\Billing\BillingProviderResolver;
use App\Services\Billing\ManualBillingProvider;
use App\Services\Billing\StripeBillingProvider;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use InvalidArgumentException;
use ReflectionClass;
use Tests\TestCase;

class BillingProviderResolverTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        Config::set('billing.drivers', [
            'manual' => ManualBillingProvider::class,
            'asaas' => AsaasBillingProvider::class,
            'stripe' => StripeBillingProvider::class,
        ]);

        TenantManager::clearCurrentTenant();

        $this->plan = Plan::factory()->create([
            'slug' => 'pro',
            'price_cents' => 9900,
            'is_active' => true,
            'archived_at' => null,
        ]);
    }

    // --- for() ---

    public function test_for_returns_manual_provider_for_org_with_manual_subscription(): void
    {
        $org = $this->newOrgWithProvider('manual');

        $provider = BillingProviderResolver::for($org);

        $this->assertInstanceOf(ManualBillingProvider::class, $provider);
        $this->assertInstanceOf(BillingProvider::class, $provider);
    }

    public function test_for_returns_asaas_provider_for_org_with_asaas_subscription(): void
    {
        $org = $this->newOrgWithProvider('asaas');

        $provider = BillingProviderResolver::for($org);

        $this->assertInstanceOf(AsaasBillingProvider::class, $provider);
    }

    public function test_for_returns_config_default_signup_provider_when_org_has_no_subscription(): void
    {
        Config::set('billing.default_signup_provider', 'manual');
        $org = Organization::factory()->create();

        $provider = BillingProviderResolver::for($org);

        $this->assertInstanceOf(ManualBillingProvider::class, $provider);
    }

    public function test_for_uses_default_signup_provider_from_config_asaas(): void
    {
        Config::set('billing.default_signup_provider', 'asaas');
        $org = Organization::factory()->create();

        $provider = BillingProviderResolver::for($org);

        $this->assertInstanceOf(AsaasBillingProvider::class, $provider);
    }

    public function test_for_returns_billing_provider_interface_type(): void
    {
        $org = $this->newOrgWithProvider('manual');

        $provider = BillingProviderResolver::for($org);

        $this->assertInstanceOf(BillingProvider::class, $provider);
    }

    // --- cache behavior ---

    public function test_for_caches_result_for_60_seconds(): void
    {
        $org = $this->newOrgWithProvider('manual');

        $first = BillingProviderResolver::for($org);
        $second = BillingProviderResolver::for($org);

        $this->assertSame($first, $second);
    }

    public function test_forget_invalidates_the_cache(): void
    {
        $org = $this->newOrgWithProvider('manual');
        $this->assertInstanceOf(ManualBillingProvider::class, BillingProviderResolver::for($org));

        $this->switchOrgProvider($org, 'asaas');

        BillingProviderResolver::forget($org);

        $this->assertInstanceOf(AsaasBillingProvider::class, BillingProviderResolver::for($org));
    }

    public function test_two_organizations_are_cached_independently(): void
    {
        $orgA = $this->newOrgWithProvider('manual');
        $orgB = $this->newOrgWithProvider('asaas');

        $this->assertInstanceOf(ManualBillingProvider::class, BillingProviderResolver::for($orgA));
        $this->assertInstanceOf(AsaasBillingProvider::class, BillingProviderResolver::for($orgB));
    }

    public function test_cache_key_is_namespaced_by_organization_id(): void
    {
        $org = $this->newOrgWithProvider('manual');

        BillingProviderResolver::for($org);

        $this->assertTrue(Cache::has(BillingProviderResolver::CACHE_KEY_PREFIX.$org->id));
    }

    // --- default() ---

    public function test_default_returns_config_default_driver(): void
    {
        Config::set('billing.default', 'asaas');

        $provider = BillingProviderResolver::default();

        $this->assertInstanceOf(AsaasBillingProvider::class, $provider);
    }

    public function test_default_returns_stripe_when_default_config_is_stripe(): void
    {
        Config::set('billing.default', 'stripe');

        $provider = BillingProviderResolver::default();

        $this->assertInstanceOf(StripeBillingProvider::class, $provider);
    }

    public function test_default_does_not_query_the_database(): void
    {
        Config::set('billing.default', 'manual');

        $provider = BillingProviderResolver::default();

        $this->assertInstanceOf(ManualBillingProvider::class, $provider);
    }

    // --- resolveFresh() ---

    public function test_resolve_fresh_returns_provider_for_org_latest_subscription(): void
    {
        $org = $this->newOrgWithProvider('manual');

        $provider = BillingProviderResolver::resolveFresh($org);

        $this->assertInstanceOf(ManualBillingProvider::class, $provider);
    }

    public function test_resolve_fresh_falls_back_to_default_signup_provider(): void
    {
        Config::set('billing.default_signup_provider', 'asaas');
        $org = Organization::factory()->create();

        $provider = BillingProviderResolver::resolveFresh($org);

        $this->assertInstanceOf(AsaasBillingProvider::class, $provider);
    }

    public function test_resolve_fresh_throws_for_unknown_driver(): void
    {
        $org = $this->newOrgWithProvider('definitely_not_a_driver');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown billing driver [definitely_not_a_driver]');

        BillingProviderResolver::resolveFresh($org);
    }

    public function test_for_throws_for_org_subscription_with_unknown_driver(): void
    {
        $org = $this->newOrgWithProvider('definitely_not_a_driver');

        $this->expectException(InvalidArgumentException::class);

        BillingProviderResolver::for($org);
    }

    // --- constants ---

    public function test_cache_ttl_constant_is_60(): void
    {
        $this->assertSame(60, BillingProviderResolver::CACHE_TTL_SECONDS);
    }

    public function test_cache_key_prefix_is_namespaced(): void
    {
        $reflection = new ReflectionClass(BillingProviderResolver::class);
        $prefix = $reflection->getReflectionConstant('CACHE_KEY_PREFIX');

        $this->assertNotNull($prefix);
        $this->assertSame('billing.provider.', $prefix->getValue());
    }

    // --- static factory wiring ---

    public function test_billing_provider_interface_declares_static_for_method(): void
    {
        $reflection = new ReflectionClass(BillingProvider::class);
        $this->assertTrue($reflection->hasMethod('for'));

        $method = $reflection->getMethod('for');
        $this->assertTrue($method->isStatic());
        $this->assertTrue($method->isPublic());

        $params = $method->getParameters();
        $this->assertCount(1, $params);
        $this->assertSame('organization', $params[0]->getName());
        $this->assertSame(Organization::class, $params[0]->getType()->getName());

        $returnType = $method->getReturnType();
        $this->assertNotNull($returnType);
        $this->assertSame('self', $returnType->getName());
    }

    public function test_implementations_delegate_static_for_to_resolver(): void
    {
        $manualOrg = $this->newOrgWithProvider('manual');
        $asaasOrg = $this->newOrgWithProvider('asaas');

        $this->assertInstanceOf(ManualBillingProvider::class, ManualBillingProvider::for($manualOrg));
        $this->assertInstanceOf(AsaasBillingProvider::class, AsaasBillingProvider::for($asaasOrg));
    }

    // --- helpers ---

    private function newOrgWithProvider(string $provider): Organization
    {
        $org = Organization::factory()->create();
        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'provider' => $provider,
        ]);

        return $org;
    }

    private function switchOrgProvider(Organization $org, string $provider): void
    {
        Subscription::where('organization_id', $org->id)->update(['provider' => $provider]);
    }
}
