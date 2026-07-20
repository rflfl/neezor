<?php

namespace Tests\Unit\Services\Billing;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasSubscription;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\ManualBillingProvider;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class AsaasBillingProviderChangePlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('billing.drivers', [
            'manual' => ManualBillingProvider::class,
            'asaas' => AsaasBillingProvider::class,
        ]);

        TenantManager::clearCurrentTenant();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_change_plan_records_price_drift_audit_log_when_remote_update_fails(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'active']);
        $oldPlan = Plan::factory()->create(['slug' => 'basic', 'price_cents' => 7900, 'is_active' => true]);
        $newPlan = Plan::factory()->create(['slug' => 'pro', 'price_cents' => 14900, 'is_active' => true]);

        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $oldPlan->id,
            'status' => 'active',
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_123',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('updateSubscriptionValue')
            ->once()
            ->with('sub_remote_123', 14900)
            ->andThrow(new RuntimeException('Asaas 500'));

        $provider = new AsaasBillingProvider(new AuditLogger, $asaasClient);

        $provider->changePlan($org, $newPlan);

        $this->assertSame(
            'active',
            $subscription->fresh()->status,
            'local plan change still proceeds even when the remote update fails',
        );

        $this->assertDatabaseHas(AuditLog::class, [
            'action' => 'subscription.asaas_price_drift',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $log = AuditLog::where('action', 'subscription.asaas_price_drift')->first();
        $this->assertSame($subscription->id, $log->metadata['subscription_id']);
        $this->assertSame($oldPlan->id, $log->metadata['old_plan_id']);
        $this->assertSame($newPlan->id, $log->metadata['new_plan_id']);
        $this->assertSame(14900, $log->metadata['new_price_cents']);
        $this->assertSame('Asaas 500', $log->metadata['error']);
    }

    public function test_change_plan_does_not_record_drift_audit_log_when_remote_update_succeeds(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'active']);
        $oldPlan = Plan::factory()->create(['slug' => 'basic', 'price_cents' => 7900, 'is_active' => true]);
        $newPlan = Plan::factory()->create(['slug' => 'pro', 'price_cents' => 14900, 'is_active' => true]);

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $oldPlan->id,
            'status' => 'active',
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_123',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('updateSubscriptionValue')
            ->once()
            ->with('sub_remote_123', 14900)
            ->andReturn(new AsaasSubscription(
                id: 'sub_remote_123',
                customer: 'cus_1',
                status: 'ACTIVE',
                value: 14900,
                cycle: 'MONTHLY',
                nextDueDate: null,
                externalReference: null,
            ));

        $provider = new AsaasBillingProvider(new AuditLogger, $asaasClient);

        $provider->changePlan($org, $newPlan);

        $this->assertDatabaseMissing(AuditLog::class, [
            'action' => 'subscription.asaas_price_drift',
        ]);
    }
}
