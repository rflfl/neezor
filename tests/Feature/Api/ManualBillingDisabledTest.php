<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\BillingProviderResolver;
use App\Services\Billing\ManualBillingProvider;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ManualBillingDisabledTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_manual_configuration_resolves_to_asaas_without_remote_requests(): void
    {
        Http::preventStrayRequests();
        config(['billing.default' => 'manual', 'billing.default_signup_provider' => 'manual']);
        $this->assertInstanceOf(AsaasBillingProvider::class, BillingProviderResolver::default());
        $this->assertInstanceOf(AsaasBillingProvider::class, BillingProviderResolver::for($this->organization));
        Http::assertNothingSent();
    }

    public function test_cached_manual_provider_is_discarded_without_creating_a_remote_subscription(): void
    {
        Http::preventStrayRequests();
        $subscription = Subscription::factory()->create([
            'organization_id' => $this->organization->id, 'provider' => 'manual',
        ]);
        Cache::put(BillingProviderResolver::CACHE_KEY_PREFIX.$this->organization->id, new ManualBillingProvider(new AuditLogger), 60);

        $this->assertInstanceOf(AsaasBillingProvider::class, BillingProviderResolver::for($this->organization));
        $this->assertNull($subscription->fresh()->provider_subscription_id);
        Http::assertNothingSent();
    }

    public function test_legacy_manual_account_is_prompted_to_set_up_payment(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();
        Subscription::factory()->create([
            'organization_id' => $this->organization->id, 'provider' => 'manual', 'status' => 'active',
        ]);

        $this->actingAs($user)->getJson('/api/billing/snapshot')
            ->assertOk()
            ->assertJsonPath('payment_method.provider', 'asaas')
            ->assertJsonPath('payment_method.status', 'none');
        Http::assertNothingSent();
    }

    public function test_database_defaults_new_subscriptions_to_asaas(): void
    {
        TenantManager::clearCurrentTenant();
        $org = Organization::factory()->create();
        $attributes = Subscription::factory()->raw(['organization_id' => $org->id]);
        unset($attributes['provider']);
        $subscription = Subscription::create($attributes);
        $this->assertSame('asaas', $subscription->fresh()->provider);
    }

    public function test_migration_updates_legacy_provider_without_starting_payment_or_changing_access(): void
    {
        Http::preventStrayRequests();
        $subscription = Subscription::factory()->create([
            'organization_id' => $this->organization->id, 'provider' => 'manual', 'status' => 'active',
        ]);
        $migration = require database_path('migrations/2026_12_16_000001_default_subscription_provider_to_asaas.php');
        $migration->up();
        $subscription->refresh();
        $this->assertSame('asaas', $subscription->provider);
        $this->assertSame('active', $subscription->status);
        $this->assertNull($subscription->provider_subscription_id);
        $this->assertNull($subscription->asaas_pix_authorization_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'billing.manual_disabled', 'target_id' => $this->organization->id]);
        Http::assertNothingSent();
    }
}
