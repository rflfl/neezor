<?php

namespace Tests\Feature\Console;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Billing\BillingProvider;
use App\Services\Billing\ManualBillingProvider;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ExpireTrialsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        TenantManager::clearCurrentTenant();
    }

    public function test_selects_only_trialing_subscriptions_past_trial_ends_at(): void
    {
        $expiredOrg = Organization::factory()->create();
        $futureOrg = Organization::factory()->create();
        $activeOrg = Organization::factory()->create();

        $expired = Subscription::factory()->trialing()->create([
            'organization_id' => $expiredOrg->id,
            'trial_ends_at' => now()->subDay(),
        ]);
        Subscription::factory()->trialing()->create([
            'organization_id' => $futureOrg->id,
            'trial_ends_at' => now()->addDay(),
        ]);
        Subscription::factory()->create([
            'organization_id' => $activeOrg->id,
            'status' => 'active',
        ]);

        $this->artisan('subscriptions:expire-trials')->assertSuccessful();

        $this->assertSame('suspended', $expired->fresh()->status);
        $this->assertSame('trialing', Subscription::where('organization_id', $futureOrg->id)->first()->status);
        $this->assertSame('active', Subscription::where('organization_id', $activeOrg->id)->first()->status);
    }

    public function test_transitions_subscription_to_suspended(): void
    {
        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'trial_ends_at' => now()->subDay(),
        ]);

        $this->artisan('subscriptions:expire-trials')->assertSuccessful();

        $this->assertSame('suspended', $subscription->fresh()->status);
    }

    public function test_mirrors_organization_to_suspended(): void
    {
        $org = Organization::factory()->create(['status' => 'trial']);
        Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'trial_ends_at' => now()->subDay(),
        ]);

        $this->artisan('subscriptions:expire-trials')->assertSuccessful();

        $this->assertSame('suspended', $org->fresh()->status);
    }

    public function test_writes_audit_log_with_structured_metadata(): void
    {
        $org = Organization::factory()->create();
        $trialEndsAt = now()->subDays(2);
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'trial_ends_at' => $trialEndsAt,
        ]);

        $this->artisan('subscriptions:expire-trials')->assertSuccessful();

        $log = AuditLog::where('action', 'subscription.trial_expired')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertNull($log->actor_id);
        $this->assertTrue($log->metadata['system']);
        $this->assertSame('scheduler', $log->metadata['source']);
        $this->assertSame('trialing', $log->metadata['previous_status']);
        $this->assertSame('suspended', $log->metadata['new_status']);
        $this->assertSame(
            $trialEndsAt->copy()->toIso8601String(),
            $log->metadata['previous_trial_ends_at'],
        );
    }

    public function test_is_idempotent_on_second_run(): void
    {
        $org = Organization::factory()->create();
        Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'trial_ends_at' => now()->subDay(),
        ]);

        $this->artisan('subscriptions:expire-trials')->assertSuccessful();
        $this->artisan('subscriptions:expire-trials')->assertSuccessful();

        $this->assertSame(1, AuditLog::where('action', 'subscription.trial_expired')
            ->where('target_id', $org->id)
            ->count());
        $this->assertSame('suspended', Subscription::where('organization_id', $org->id)->first()->status);
        $this->assertSame('suspended', $org->fresh()->status);
    }

    public function test_handles_empty_selection(): void
    {
        $this->artisan('subscriptions:expire-trials')->assertSuccessful();

        $this->assertSame(0, AuditLog::where('action', 'subscription.trial_expired')->count());
    }

    public function test_per_row_transaction_isolates_failure(): void
    {
        Log::spy();

        $org1 = Organization::factory()->create();
        $org2 = Organization::factory()->create();
        $org3 = Organization::factory()->create();

        Subscription::factory()->trialing()->create([
            'organization_id' => $org1->id,
            'trial_ends_at' => now()->subDay(),
        ]);
        Subscription::factory()->trialing()->create([
            'organization_id' => $org2->id,
            'trial_ends_at' => now()->subDay(),
        ]);
        Subscription::factory()->trialing()->create([
            'organization_id' => $org3->id,
            'trial_ends_at' => now()->subDay(),
        ]);

        $realBilling = new ManualBillingProvider(new AuditLogger);
        $callCount = 0;
        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('setStatus')
            ->andReturnUsing(function ($org, $status) use ($realBilling, &$callCount) {
                $callCount++;
                if ($callCount === 2) {
                    throw new RuntimeException('simulated failure on row 2');
                }

                return $realBilling->setStatus($org, $status);
            });

        $this->app->instance(BillingProvider::class, $billing);

        $exitCode = $this->artisan('subscriptions:expire-trials')->run();

        $this->assertSame(1, $exitCode);

        $this->assertSame('suspended', Subscription::where('organization_id', $org1->id)->first()->status);
        $this->assertSame('suspended', $org1->fresh()->status);

        $this->assertSame('trialing', Subscription::where('organization_id', $org2->id)->first()->status);
        $this->assertNotSame('suspended', $org2->fresh()->status);

        $this->assertSame('suspended', Subscription::where('organization_id', $org3->id)->first()->status);
        $this->assertSame('suspended', $org3->fresh()->status);

        $this->assertSame(2, AuditLog::where('action', 'subscription.trial_expired')->count());

        Log::shouldHaveReceived('info')->twice();
        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) use ($org2) {
            return $message === 'subscription.trial_expired.failed'
                && $context['organization_id'] === $org2->id;
        });
    }

    public function test_trial_extended_after_the_scan_is_not_suspended(): void
    {
        $org = Organization::factory()->create(['status' => 'trial']);
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'trial_ends_at' => now()->subDays(2),
        ]);
        $extended = false;
        DB::listen(function ($query) use ($subscription, &$extended) {
            if (! $extended && str_starts_with($query->sql, 'select') && str_contains($query->sql, '"subscriptions"')) {
                $extended = true;
                DB::table('subscriptions')->where('id', $subscription->id)->update([
                    'trial_ends_at' => now()->addDays(7),
                    'current_period_end' => now()->addDays(7),
                ]);
            }
        });

        $this->artisan('subscriptions:expire-trials')->assertSuccessful();

        $this->assertTrue($extended);
        $this->assertSame('trialing', $subscription->fresh()->status);
        $this->assertSame('trial', $org->fresh()->status);
        $this->assertDatabaseMissing('audit_logs', ['target_id' => $org->id, 'action' => 'subscription.trial_expired']);
    }

    public function test_audit_failure_rolls_back_the_expiration(): void
    {
        $org = Organization::factory()->create(['status' => 'trial']);
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'trial_ends_at' => now()->subDays(2),
        ]);
        $logger = Mockery::mock(AuditLogger::class);
        $logger->shouldReceive('log')->once()->andThrow(new RuntimeException('Audit unavailable'));
        $this->app->instance(AuditLogger::class, $logger);

        $this->artisan('subscriptions:expire-trials')->assertFailed();

        $this->assertSame('trialing', $subscription->fresh()->status);
        $this->assertSame('trial', $org->fresh()->status);
    }
}
