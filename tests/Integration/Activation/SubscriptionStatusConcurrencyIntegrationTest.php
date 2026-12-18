<?php

namespace Tests\Integration\Activation;

use App\Jobs\ReconcileAsaasRowJob;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\BillingProvider;
use App\Services\Billing\ManualBillingProvider;
use App\Services\Billing\TrialExtension;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

/** Status writers must lock the organization before the subscription, as imports do. */
class SubscriptionStatusConcurrencyIntegrationTest extends CatalogRaceTestCase
{
    private Subscription $subscription;

    public static function races(): array
    {
        $races = [];
        foreach (['asaas cancel' => ['type' => 'cancel', 'provider' => 'asaas'], 'manual cancel' => ['type' => 'cancel', 'provider' => 'manual'], 'asaas resume' => ['type' => 'resume', 'provider' => 'asaas'], 'manual resume' => ['type' => 'resume', 'provider' => 'manual'], 'reconciliation' => ['type' => 'reconcile'], 'trial expiration' => ['type' => 'expire_trial'], 'trial extension' => ['type' => 'extend_trial']] as $name => $job) {
            $races[$name.' wins'] = [$job, true];
            $races['import wins over '.$name] = [$job, false];
        }

        return $races;
    }

    #[DataProvider('races')]
    public function test_status_change_and_import_both_finish_without_deadlock(array $job, bool $billingWins): void
    {
        $this->subscribe($job['type'], expired: $job['type'] === 'expire_trial');
        $batch = $this->prepareServices('Corte', 'Cor');
        $billing = ['billing' => ['actor' => $this->actor->id] + $job];
        $import = ['import' => $this->confirm($batch)];

        $results = $billingWins ? $this->race($billing, $import) : $this->race($import, $billing);

        $expected = ['cancel' => [['status' => 'canceled'], 'canceled', 'suspended'], 'resume' => [['status' => 'active'], 'active', 'active'], 'reconcile' => [['status' => 'suspended'], 'suspended', 'suspended'], 'expire_trial' => [['exit' => 0], 'suspended', 'suspended'], 'extend_trial' => [['status' => 200], 'trialing', 'trial']][$job['type']];
        $this->assertSame($expected[0], $results['billing']);
        $this->assertSame([$expected[1], $expected[2]], [$this->subscription->fresh()->status, $this->salon->fresh()->status]);
        $this->assertSame(2, $results['import']['body']['created']);
        $this->assertSame(2, Service::count());
        foreach (['billing', 'import'] as $name) {
            $this->assertFileDoesNotExist($this->directory.'/'.$name.'.rollbacks');
        }
    }

    public static function retriedWriters(): array
    {
        return [
            'asaas cancel' => ['cancel', AsaasBillingProvider::class, 'canceled', 'suspended'],
            'manual cancel' => ['cancel', ManualBillingProvider::class, 'canceled', 'suspended'],
            'asaas resume' => ['resume', AsaasBillingProvider::class, 'active', 'active'],
            'manual resume' => ['resume', ManualBillingProvider::class, 'active', 'active'],
            'reconciliation' => ['reconcile', null, 'suspended', 'suspended'],
            'trial expiration' => ['expire', null, 'suspended', 'suspended'],
            'trial extension' => ['extend', null, 'trialing', 'trial'],
        ];
    }

    /** A rolled back attempt must not leave models looking saved, or the retry would skip their writes. */
    #[DataProvider('retriedWriters')]
    public function test_retry_after_contention_persists_both_statuses(string $operation, ?string $provider, string $subscriptionStatus, string $organizationStatus): void
    {
        $this->subscribe($operation, expired: $operation === 'expire');
        if ($operation === 'extend') {
            $this->salon->update(['status' => 'active']);
        }
        $attempts = 0;
        $this->salon::updated(function () use (&$attempts): void {
            $attempts++;
        });
        // Fail only once the organization model already considers itself saved.
        $failed = false;
        $failOnce = function () use (&$attempts, &$failed): void {
            if ($attempts === 1 && ! $failed) {
                $failed = true;
                throw new PDOException('database is locked');
            }
        };
        Subscription::retrieved($failOnce);
        AuditLog::creating($failOnce);

        match ($operation) {
            'cancel' => (new $provider(app(AuditLogger::class)))->cancel($this->salon),
            'resume' => (new $provider(app(AuditLogger::class)))->resume($this->salon),
            'reconcile' => $this->reconcile(),
            'expire' => Artisan::call('subscriptions:expire-trials'),
            'extend' => app(TrialExtension::class)->extend($this->salon, now()->addDays(30)),
        };

        $this->assertSame(2, $attempts);
        $this->assertSame([$subscriptionStatus, $organizationStatus], [$this->subscription->fresh()->status, $this->salon->fresh()->status]);
        if (! in_array($operation, ['expire', 'reconcile'], true)) {
            $this->assertSame($organizationStatus, $this->salon->status);
        }
    }

    private function reconcile(): void
    {
        Http::fake(['*' => Http::response(['id' => 'sub_race', 'status' => 'INACTIVE'])]);
        (new ReconcileAsaasRowJob($this->subscription->id))->handle(new AsaasClient('https://example.invalid', 'fake-key'), app(AuditLogger::class));
    }

    private function subscribe(string $operation, bool $expired): void
    {
        $this->app->bind(BillingProvider::class, AsaasBillingProvider::class);
        $plan = Plan::factory()->create(['slug' => 'race', 'features' => ['max_services' => 2]]);
        $trial = ! in_array($operation, ['cancel', 'resume', 'reconcile'], true);
        $this->salon->update(['plan' => 'race', 'status' => $trial ? 'trial' : ($operation === 'resume' ? 'suspended' : 'active')]);
        $this->subscription = Subscription::factory()->create(['organization_id' => $this->salon->id, 'plan_id' => $plan->id, 'provider' => 'asaas', 'provider_subscription_id' => $operation === 'reconcile' ? 'sub_race' : null, 'status' => $trial ? 'trialing' : ($operation === 'resume' ? 'canceled' : 'active'), 'trial_ends_at' => $trial ? ($expired ? now()->subDay() : now()->addDays(3)) : null]);
    }
}
