<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;

class TrialExtensionTest extends AdminTestCase
{
    public static function providers(): array
    {
        return [['manual'], ['asaas']];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        Http::preventStrayRequests();
    }

    #[DataProvider('providers')]
    public function test_extension_adds_days_to_the_remaining_trial(string $provider): void
    {
        config(['billing.default' => $provider]);
        $org = Organization::factory()->create(['status' => 'trial']);
        $originalEnd = now()->addDays(14);
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'provider' => $provider,
            'trial_ends_at' => $originalEnd,
            'current_period_end' => $originalEnd,
        ]);

        $this->actingAs($this->superAdmin)->postJson("/api/admin/tenants/{$org->id}/extend-trial", [
            'days' => 7,
            'reason' => 'Mais tempo para avaliação',
        ])->assertOk();

        $expectedEnd = $originalEnd->copy()->addDays(7);
        $this->assertTrue($subscription->fresh()->trial_ends_at->equalTo($expectedEnd));
        $this->assertTrue($subscription->fresh()->current_period_end->equalTo($expectedEnd));
        $log = AuditLog::where('action', 'tenant.extend_trial')->where('target_id', $org->id)->firstOrFail();
        $this->assertSame($originalEnd->toDateTimeString(), $log->metadata['previous_trial_ends_at']);
        $this->assertSame($expectedEnd->toDateTimeString(), $log->metadata['new_trial_ends_at']);
    }

    #[DataProvider('providers')]
    public function test_expired_trial_gets_the_full_requested_period_from_now(string $provider): void
    {
        config(['billing.default' => $provider]);
        $org = Organization::factory()->create(['status' => 'trial']);
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'provider' => $provider,
            'trial_ends_at' => now()->subDays(20),
        ]);

        $this->actingAs($this->superAdmin)->postJson("/api/admin/tenants/{$org->id}/extend-trial", [
            'days' => 7,
            'reason' => 'Retomar a avaliação do sistema',
        ])->assertOk();

        $this->assertTrue($subscription->fresh()->trial_ends_at->equalTo(now()->addDays(7)));
    }

    #[DataProvider('providers')]
    public function test_extension_restores_a_trial_suspended_by_expiration(string $provider): void
    {
        config(['billing.default' => $provider]);
        $org = Organization::factory()->create(['status' => 'trial']);
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'provider' => $provider,
            'trial_ends_at' => now()->subDays(2),
        ]);
        $this->artisan('subscriptions:expire-trials')->assertSuccessful();
        $this->assertSame('suspended', $org->fresh()->status);

        $this->actingAs($this->superAdmin)->postJson("/api/admin/tenants/{$org->id}/extend-trial", [
            'days' => 7,
            'reason' => 'Retomar a avaliação do sistema',
        ])->assertOk();

        $this->assertSame('trialing', $subscription->fresh()->status);
        $this->assertSame('trial', $org->fresh()->status);
        $this->assertTrue($subscription->fresh()->trial_ends_at->equalTo(now()->addDays(7)));
        $this->artisan('subscriptions:expire-trials')->assertSuccessful();
        $this->assertSame('trialing', $subscription->fresh()->status);
    }

    #[DataProvider('providers')]
    public function test_extension_does_not_restore_an_explicitly_suspended_tenant(string $provider): void
    {
        config(['billing.default' => $provider]);
        $org = Organization::factory()->create(['status' => 'trial']);
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'provider' => $provider,
            'trial_ends_at' => now()->subDays(2),
        ]);
        $this->artisan('subscriptions:expire-trials')->assertSuccessful();
        $this->actingAs($this->superAdmin)->postJson("/api/admin/tenants/{$org->id}/change-status", [
            'status' => 'suspended',
            'reason' => 'Suspensão administrativa explícita',
        ])->assertOk();

        $this->postJson("/api/admin/tenants/{$org->id}/extend-trial", [
            'days' => 7,
            'reason' => 'Não deve remover a suspensão',
        ])->assertUnprocessable();

        $this->assertSame('suspended', $subscription->fresh()->status);
        $this->assertDatabaseMissing('audit_logs', ['target_id' => $org->id, 'action' => 'tenant.extend_trial']);
    }

    public function test_extension_rolls_back_when_the_audit_cannot_be_written(): void
    {
        $org = Organization::factory()->create(['status' => 'trial']);
        $originalEnd = now()->addDays(14);
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'trial_ends_at' => $originalEnd,
        ]);
        $logger = Mockery::mock(AuditLogger::class);
        $logger->shouldReceive('log')->once()->andThrow(new \RuntimeException('Audit unavailable'));
        $this->app->instance(AuditLogger::class, $logger);

        $this->actingAs($this->superAdmin)->postJson("/api/admin/tenants/{$org->id}/extend-trial", [
            'days' => 7,
            'reason' => 'Testar atomicidade da extensão',
        ])->assertServerError();

        $this->assertTrue($subscription->fresh()->trial_ends_at->equalTo($originalEnd));
    }

    #[DataProvider('providers')]
    public function test_extension_cannot_restore_a_paid_subscription_with_trial_history(string $provider): void
    {
        config(['billing.default' => $provider]);
        $org = Organization::factory()->create(['status' => 'trial']);
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'provider' => $provider,
            'trial_ends_at' => now()->subDays(2),
        ]);
        $this->artisan('subscriptions:expire-trials')->assertSuccessful();
        $subscription->update(['last_charge_at' => now()->subDay()]);

        $this->actingAs($this->superAdmin)->postJson("/api/admin/tenants/{$org->id}/extend-trial", [
            'days' => 7,
            'reason' => 'Assinatura já teve cobrança paga',
        ])->assertUnprocessable();

        $this->assertSame('suspended', $subscription->fresh()->status);
        $this->assertSame('suspended', $org->fresh()->status);
    }
}
