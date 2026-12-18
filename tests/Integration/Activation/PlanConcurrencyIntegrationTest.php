<?php

namespace Tests\Integration\Activation;

use App\Models\ImportBatch;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** Every import has two new services; the small plan admits one and the large plan admits two. */
class PlanConcurrencyIntegrationTest extends CatalogRaceTestCase
{
    private const STALE = ['status' => 409, 'code' => 'preview_changed'];

    private Plan $small;

    private Plan $large;

    protected function setUp(): void
    {
        parent::setUp();
        $this->small = Plan::factory()->create(['slug' => 'race-small', 'features' => ['max_services' => 1]]);
        $this->large = Plan::factory()->create(['slug' => 'race-large', 'features' => ['max_services' => 2]]);
    }

    public static function capEdits(): array
    {
        return ['reduced' => [2, 1, 0], 'raised' => [1, 2, 2]];
    }

    #[DataProvider('capEdits')]
    public function test_import_waits_for_a_winning_cap_edit_and_uses_the_new_cap(int $before, int $after, int $created): void
    {
        $plan = $before === 2 ? $this->large : $this->small;
        $this->subscribe($this->salon, $plan);
        $batch = $this->prepareServices('Corte', 'Cor');

        $results = $this->race(['edit' => $this->edit($plan, $after)], ['import' => $this->confirm($batch)], ['import']);

        $this->assertImport($created, $results['import'], $batch, $this->salon);
        $this->assertSame($after, $plan->fresh()->features->max_services);
        $this->assertNoRollback('edit', 'import');
    }

    public function test_cap_edit_waits_for_a_winning_import(): void
    {
        $this->subscribe($this->salon, $this->large);
        $batch = $this->prepareServices('Corte', 'Cor');

        $results = $this->race(['import' => $this->confirm($batch)], ['edit' => $this->edit($this->large, 1)], ['edit']);

        $this->assertImport(2, $results['import'], $batch, $this->salon);
        $this->assertSame(1, $this->large->fresh()->features->max_services);
        $this->assertNoRollback('edit', 'import');
    }

    public static function providersAndOrders(): array
    {
        return ['asaas, billing wins' => ['asaas', true], 'asaas, import wins' => ['asaas', false], 'manual, billing wins' => ['manual', true], 'manual, import wins' => ['manual', false]];
    }

    #[DataProvider('providersAndOrders')]
    public function test_subscription_creation_and_import_serialize(string $provider, bool $billingWins): void
    {
        $this->salon->update(['plan' => $this->large->slug]);
        $batch = $this->prepareServices('Corte', 'Cor');

        $results = $this->raceBilling(['type' => 'start_trial', 'provider' => $provider, 'plan' => $this->small->id], $batch, $billingWins);

        $this->assertSame(['plan' => $this->small->id], $results['billing']);
        $this->assertImport($billingWins ? 0 : 2, $results['import'], $batch, $this->salon);
        $this->assertSame($this->small->id, Subscription::sole()->plan_id);
        $this->assertSame($this->small->slug, $this->salon->fresh()->plan);
        $this->assertNoRollback('billing', 'import');
    }

    #[DataProvider('providersAndOrders')]
    public function test_immediate_plan_change_and_import_serialize(string $provider, bool $billingWins): void
    {
        $subscription = $this->subscribe($this->salon, $this->large, ['status' => 'trialing']);
        $batch = $this->prepareServices('Corte', 'Cor');

        $results = $this->raceBilling(['type' => 'change_plan', 'provider' => $provider, 'plan' => $this->small->id], $batch, $billingWins);

        $this->assertSame(['plan' => $this->small->id, 'scheduled' => null], $results['billing']);
        $this->assertImport($billingWins ? 0 : 2, $results['import'], $batch, $this->salon);
        $this->assertSame([$this->small->id, $this->small->slug], [$subscription->fresh()->plan_id, $this->salon->fresh()->plan]);
        $this->assertNoRollback('billing', 'import');
    }

    public static function winners(): array
    {
        return ['billing wins' => [true], 'import wins' => [false]];
    }

    #[DataProvider('winners')]
    public function test_scheduling_a_change_keeps_the_current_cap_for_the_import(bool $billingWins): void
    {
        $subscription = $this->subscribe($this->salon, $this->large);
        $batch = $this->prepareServices('Corte', 'Cor');

        $results = $this->raceBilling(['type' => 'change_plan', 'provider' => 'asaas', 'plan' => $this->small->id], $batch, $billingWins);

        $this->assertSame(['plan' => $this->large->id, 'scheduled' => $this->small->id], $results['billing']);
        $this->assertImport(2, $results['import'], $batch, $this->salon);
        $this->assertSame([$this->large->id, $this->small->id], [$subscription->fresh()->plan_id, $subscription->fresh()->scheduled_plan_id]);
        $this->assertNoRollback('billing', 'import');
    }

    #[DataProvider('winners')]
    public function test_applying_a_due_change_and_import_serialize(bool $billingWins): void
    {
        $subscription = $this->subscribe($this->salon, $this->large, ['scheduled_plan_id' => $this->small->id, 'scheduled_plan_starts_at' => now()->subMinute()]);
        $batch = $this->prepareServices('Corte', 'Cor');

        $results = $this->raceBilling(['type' => 'scheduler'], $batch, $billingWins);

        $this->assertSame(['exit' => 0], $results['billing']);
        $this->assertImport($billingWins ? 0 : 2, $results['import'], $batch, $this->salon);
        $this->assertSame([$this->small->id, null, $this->small->slug], [$subscription->fresh()->plan_id, $subscription->fresh()->scheduled_plan_id, $this->salon->fresh()->plan]);
        $this->assertNoRollback('billing', 'import');
    }

    public function test_one_cap_edit_reaches_imports_of_two_salons_on_the_same_plan(): void
    {
        [$other, $batch, $otherBatch] = $this->twoSalonsOnTheLargePlan();

        $results = $this->race(['edit' => $this->edit($this->large, 1)], ['import' => $this->confirm($batch), 'other' => $this->confirmFor($other, $otherBatch)], ['import', 'other']);

        $this->assertImport(0, $results['import'], $batch, $this->salon);
        $this->assertImport(0, $results['other'], $otherBatch, $other);
        $this->assertNoRollback('edit', 'import', 'other');
    }

    public function test_two_salons_on_the_same_plan_import_before_the_cap_edit(): void
    {
        [$other, $batch, $otherBatch] = $this->twoSalonsOnTheLargePlan();
        $imports = ['import' => $this->confirm($batch), 'other' => $this->confirmFor($other, $otherBatch)];

        if ($this->locksRows()) {
            // Both salons hold the shared plan lock at once and the edit waits for both.
            $results = $this->race($imports, ['edit' => $this->edit($this->large, 1)], ['edit']);
            $this->assertSame(1, $this->large->fresh()->features->max_services);
        } else {
            $results = $this->race(['import' => $imports['import']], ['other' => $imports['other']]);
        }

        $this->assertImport(2, $results['import'], $batch, $this->salon);
        $this->assertImport(2, $results['other'], $otherBatch, $other);
        $this->assertNoRollback(...array_keys($results));
    }

    /** Both look for a missing subscription under a range lock before inserting; a database deadlock here must be absorbed. */
    public function test_two_salons_starting_their_first_subscription_both_finish(): void
    {
        $other = Organization::factory()->create();
        $jobs = [];
        foreach (['first' => $this->salon, 'second' => $other] as $name => $salon) {
            $jobs[$name] = ['type' => 'start_trial', 'provider' => 'asaas', 'plan' => $this->small->id, 'organization' => $salon->id, 'actor' => $this->actor->id, 'before_insert' => true];
        }

        if ($this->locksRows()) {
            // Both already own the range lock that blocks the other's insert, so one of them must be rolled back and retried.
            $results = $this->race($jobs, []);
            $this->assertNotSame([], glob($this->directory.'/*.rollbacks'));
        } else {
            $results = $this->race(['first' => $jobs['first']], ['second' => $jobs['second']]);
        }

        $this->assertSame(['first' => ['plan' => $this->small->id], 'second' => ['plan' => $this->small->id]], $results);
        $this->assertSame([1, 1], [$this->subscriptions($this->salon), $this->subscriptions($other)]);
    }

    private function raceBilling(array $billing, ImportBatch $batch, bool $billingWins): array
    {
        $jobs = ['billing' => ['actor' => $this->actor->id] + $billing, 'import' => $this->confirm($batch)];

        return $billingWins
            ? $this->race(['billing' => $jobs['billing']], ['import' => $jobs['import']])
            : $this->race(['import' => $jobs['import']], ['billing' => $jobs['billing']]);
    }

    private function edit(Plan $plan, int $cap): array
    {
        return ['type' => 'plan_edit', 'actor' => $this->actor->id, 'plan' => $plan->id, 'cap' => $cap];
    }

    private function confirmFor(Organization $salon, ImportBatch $batch): array
    {
        return ['organization' => $salon->id] + $this->confirm($batch);
    }

    private function subscribe(Organization $salon, Plan $plan, array $attributes = []): Subscription
    {
        $salon->update(['plan' => $plan->slug]);

        return Subscription::factory()->create(['organization_id' => $salon->id, 'plan_id' => $plan->id] + $attributes);
    }

    private function twoSalonsOnTheLargePlan(): array
    {
        $this->subscribe($this->salon, $this->large);
        $batch = $this->prepareServices('Corte', 'Cor');
        $other = Organization::factory()->create();
        TenantManager::setCurrentTenant($other);
        $this->actor = User::factory()->create();
        $this->subscribe($other, $this->large);
        $otherBatch = $this->prepareServices('Corte', 'Cor');
        TenantManager::setCurrentTenant($this->salon);

        return [$other, $batch, $otherBatch];
    }

    /** Either the whole batch is admitted or nothing is. */
    private function assertImport(int $created, array $result, ImportBatch $batch, Organization $salon): void
    {
        $created === 0 ? $this->assertSame(self::STALE, $result) : $this->assertSame($created, $result['body']['created']);
        $this->assertSame($created, Service::withoutGlobalScopes()->where('organization_id', $salon->id)->count());
        $this->assertSame($created === 0 ? 'stale' : 'confirmed', ImportBatch::withoutGlobalScopes()->findOrFail($batch->id)->state);
    }

    /** Success after a retry would hide a deadlock caused by a reversed lock order. */
    private function assertNoRollback(string ...$names): void
    {
        foreach ($names as $name) {
            $this->assertFileDoesNotExist($this->directory.'/'.$name.'.rollbacks');
        }
    }

    private function subscriptions(Organization $salon): int
    {
        return Subscription::withoutGlobalScopes()->where('organization_id', $salon->id)->count();
    }

    private function locksRows(): bool
    {
        return DB::connection()->getDriverName() === 'mysql';
    }
}
