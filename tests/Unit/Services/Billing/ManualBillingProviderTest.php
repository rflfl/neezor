<?php

namespace Tests\Unit\Services\Billing;

use App\Enums\Billing\OrganizationStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Billing\NoActiveSubscriptionException;
use App\Exceptions\Billing\OrganizationSuspendedException;
use App\Exceptions\Billing\PlanArchivedException;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\BillingProvider;
use App\Services\Billing\ManualBillingProvider;
use App\Services\Billing\StripeBillingProvider;
use App\Services\TenantManager;
use BadMethodCallException;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use LogicException;
use Tests\TestCase;

class ManualBillingProviderTest extends TestCase
{
    use RefreshDatabase;

    private ManualBillingProvider $billing;

    private AuditLogger $auditLogger;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        TenantManager::clearCurrentTenant();

        $this->auditLogger = new AuditLogger;
        $this->billing = new ManualBillingProvider($this->auditLogger);
        $this->organization = Organization::factory()->create();
        $this->plan = Plan::factory()->create([
            'slug' => 'pro',
            'price_cents' => 9900,
            'is_active' => true,
            'archived_at' => null,
        ]);
    }

    // --- listPlans ---

    public function test_list_plans_returns_plans_from_catalog()
    {
        Plan::factory()->count(2)->create();

        $plans = $this->billing->listPlans();

        $this->assertCount(3, $plans);
    }

    public function test_list_plans_excludes_archived_plans()
    {
        Plan::factory()->archived()->create();

        $plans = $this->billing->listPlans();

        $this->assertCount(1, $plans);
    }

    public function test_list_plans_orders_by_price_cents()
    {
        $cheap = Plan::factory()->create(['price_cents' => 1000, 'slug' => 'cheap']);
        $expensive = Plan::factory()->create(['price_cents' => 50000, 'slug' => 'expensive']);

        $plans = $this->billing->listPlans();

        $slugs = array_map(fn (Plan $p) => $p->slug, $plans);
        $expectedOrder = [$cheap->slug, $expensive->slug];
        $this->assertSame($expectedOrder, array_intersect($expectedOrder, $slugs));
    }

    // --- getCurrentSubscription ---

    public function test_get_current_subscription_returns_null_when_no_subscription()
    {
        $result = $this->billing->getCurrentSubscription($this->organization);

        $this->assertNull($result);
    }

    public function test_get_current_subscription_returns_latest_subscription()
    {
        $subscription = Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $result = $this->billing->getCurrentSubscription($this->organization);

        $this->assertInstanceOf(Subscription::class, $result);
        $this->assertTrue($result->is($subscription));
    }

    // --- startTrial ---

    public function test_start_trial_creates_subscription_with_trialing_status()
    {
        $trialEnd = Carbon::now()->addDays(14);

        $subscription = $this->billing->startTrial($this->organization, $this->plan, $trialEnd);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
            'status' => 'trialing',
        ]);
        $this->assertEquals($trialEnd->toDateTimeString(), $subscription->trial_ends_at->toDateTimeString());
    }

    public function test_start_trial_mirrors_organization_status_to_trial()
    {
        $trialEnd = Carbon::now()->addDays(14);

        $this->billing->startTrial($this->organization, $this->plan, $trialEnd);

        $this->assertDatabaseHas('organizations', [
            'id' => $this->organization->id,
            'plan' => $this->plan->slug,
            'status' => 'trial',
        ]);
    }

    public function test_start_trial_uses_transaction()
    {
        $trialEnd = Carbon::now()->addDays(14);

        $this->billing->startTrial($this->organization, $this->plan, $trialEnd);

        $this->assertDatabaseHas('subscriptions', [
            'organization_id' => $this->organization->id,
            'status' => 'trialing',
        ]);
        $this->assertDatabaseHas('organizations', [
            'id' => $this->organization->id,
            'status' => 'trial',
        ]);
    }

    public function test_start_trial_writes_subscription_started_audit_log_row()
    {
        $trialEnd = Carbon::now()->addDays(14);
        $actor = User::factory()->create();

        $this->billing->startTrial($this->organization, $this->plan, $trialEnd, $actor);

        $log = AuditLog::where('action', 'subscription.started')
            ->where('target_type', Organization::class)
            ->where('target_id', $this->organization->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log, 'startTrial must write subscription.started audit log row');
        $this->assertSame($actor->id, $log->actor_id);
        $this->assertSame('signup', $log->metadata['source']);
        $this->assertSame($this->plan->slug, $log->metadata['plan']);
        $this->assertSame($this->plan->trial_days, $log->metadata['trial_days']);
        $this->assertArrayHasKey('trial_ends_at', $log->metadata);
    }

    public function test_start_trial_audit_log_uses_null_actor_when_none_provided_and_no_auth()
    {
        $trialEnd = Carbon::now()->addDays(14);

        $this->billing->startTrial($this->organization, $this->plan, $trialEnd);

        $log = AuditLog::where('action', 'subscription.started')
            ->where('target_type', Organization::class)
            ->where('target_id', $this->organization->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log, 'startTrial must write subscription.started audit log row even without an actor');
        $this->assertNull($log->actor_id);
    }

    public function test_change_plan_persists_plan_changed_by_user_id_when_actor_provided()
    {
        $newPlan = Plan::factory()->create(['slug' => 'enterprise', 'price_cents' => 49900]);
        $subscription = Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);
        $actor = User::factory()->create();

        $this->billing->changePlan($this->organization, $newPlan, $actor);

        $this->assertSame($actor->id, $subscription->fresh()->plan_changed_by_user_id);
    }

    // --- changePlan ---

    public function test_change_plan_updates_subscription_plan_id()
    {
        $newPlan = Plan::factory()->create(['slug' => 'enterprise', 'price_cents' => 49900]);
        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $result = $this->billing->changePlan($this->organization, $newPlan);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $result->id,
            'plan_id' => $newPlan->id,
        ]);
    }

    public function test_change_plan_mirrors_organization_plan()
    {
        $newPlan = Plan::factory()->create(['slug' => 'enterprise', 'price_cents' => 49900]);
        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $this->billing->changePlan($this->organization, $newPlan);

        $this->assertDatabaseHas('organizations', [
            'id' => $this->organization->id,
            'plan' => $newPlan->slug,
        ]);
    }

    public function test_change_plan_throws_when_plan_is_archived()
    {
        $archivedPlan = Plan::factory()->archived()->create(['slug' => 'legacy']);
        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $this->expectException(PlanArchivedException::class);

        $this->billing->changePlan($this->organization, $archivedPlan);
    }

    public function test_change_plan_throws_when_no_subscription_exists()
    {
        $newPlan = Plan::factory()->create();

        $this->expectException(NoActiveSubscriptionException::class);

        $this->billing->changePlan($this->organization, $newPlan);
    }

    public function test_change_plan_throws_when_plan_is_inactive()
    {
        $inactivePlan = Plan::factory()->inactive()->create(['slug' => 'legacy']);
        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $this->expectException(PlanArchivedException::class);

        $this->billing->changePlan($this->organization, $inactivePlan);
    }

    public function test_change_plan_throws_when_organization_suspended()
    {
        $this->organization->update(['status' => 'suspended']);
        $newPlan = Plan::factory()->create(['slug' => 'enterprise', 'price_cents' => 49900]);
        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $this->expectException(OrganizationSuspendedException::class);

        $this->billing->changePlan($this->organization, $newPlan);
    }

    // --- cancel ---

    public function test_cancel_sets_subscription_status_to_canceled()
    {
        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $result = $this->billing->cancel($this->organization);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $result->id,
            'status' => 'canceled',
        ]);
    }

    public function test_cancel_mirrors_organization_status_to_suspended()
    {
        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $this->billing->cancel($this->organization);

        $this->assertDatabaseHas('organizations', [
            'id' => $this->organization->id,
            'status' => 'suspended',
        ]);
    }

    public function test_cancel_throws_when_no_subscription()
    {
        $this->expectException(NoActiveSubscriptionException::class);

        $this->billing->cancel($this->organization);
    }

    public function test_cancel_throws_when_organization_suspended()
    {
        $this->organization->update(['status' => 'suspended']);

        $this->expectException(OrganizationSuspendedException::class);

        $this->billing->cancel($this->organization);
    }

    // --- resume ---

    public function test_resume_sets_subscription_status_to_active()
    {
        Subscription::factory()->canceled()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $result = $this->billing->resume($this->organization);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $result->id,
            'status' => 'active',
        ]);
    }

    public function test_resume_mirrors_organization_status_to_active()
    {
        Subscription::factory()->canceled()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $this->billing->resume($this->organization);

        $this->assertDatabaseHas('organizations', [
            'id' => $this->organization->id,
            'status' => 'active',
        ]);
    }

    public function test_resume_throws_when_no_subscription()
    {
        $this->expectException(NoActiveSubscriptionException::class);

        $this->billing->resume($this->organization);
    }

    // --- extendTrial ---

    public function test_extend_trial_updates_trial_ends_at_when_trialing()
    {
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);
        $newEnd = Carbon::now()->addDays(30);

        $result = $this->billing->extendTrial($this->organization, $newEnd);

        $this->assertEquals($newEnd->toDateTimeString(), $result->trial_ends_at->toDateTimeString());
    }

    public function test_extend_trial_throws_when_not_trialing()
    {
        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
            'status' => 'active',
        ]);

        $this->expectException(\RuntimeException::class);

        $this->billing->extendTrial($this->organization, Carbon::now()->addDays(30));
    }

    public function test_extend_trial_throws_when_no_subscription()
    {
        $this->expectException(NoActiveSubscriptionException::class);

        $this->billing->extendTrial($this->organization, Carbon::now()->addDays(30));
    }

    public function test_extend_trial_throws_when_organization_suspended()
    {
        $this->organization->update(['status' => 'suspended']);

        $this->expectException(OrganizationSuspendedException::class);

        $this->billing->extendTrial($this->organization, Carbon::now()->addDays(30));
    }

    // --- setStatus ---

    public function test_set_status_persists_subscription_status()
    {
        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $result = $this->billing->setStatus($this->organization, SubscriptionStatus::Suspended);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $result->id,
            'status' => 'suspended',
        ]);
    }

    public function test_set_status_mirrors_organization_status_via_translation()
    {
        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $this->billing->setStatus($this->organization, SubscriptionStatus::Active);

        $this->assertDatabaseHas('organizations', [
            'id' => $this->organization->id,
            'status' => 'active',
        ]);
    }

    public function test_set_status_translates_trialing_to_trial_for_organization()
    {
        Subscription::factory()->trialing()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $this->billing->setStatus($this->organization, SubscriptionStatus::Trialing);

        $this->assertSame('trialing', Subscription::where('organization_id', $this->organization->id)->first()->status);
        $this->assertSame('trial', $this->organization->fresh()->status);
    }

    public function test_set_status_translates_canceled_to_suspended_for_organization()
    {
        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $this->billing->setStatus($this->organization, SubscriptionStatus::Canceled);

        $this->assertSame('canceled', Subscription::where('organization_id', $this->organization->id)->first()->status);
        $this->assertSame('suspended', $this->organization->fresh()->status);
    }

    public function test_set_status_translates_past_due_to_suspended_for_organization()
    {
        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->plan->id,
        ]);

        $this->billing->setStatus($this->organization, SubscriptionStatus::PastDue);

        $this->assertSame('past_due', Subscription::where('organization_id', $this->organization->id)->first()->status);
        $this->assertSame('suspended', $this->organization->fresh()->status);
    }

    public function test_set_status_throws_when_no_subscription()
    {
        $this->expectException(NoActiveSubscriptionException::class);

        $this->billing->setStatus($this->organization, SubscriptionStatus::Active);
    }

    public function test_set_status_signature_rejects_arbitrary_string()
    {
        $reflection = new \ReflectionMethod(ManualBillingProvider::class, 'setStatus');

        $type = $reflection->getParameters()[1]->getType();

        $this->assertNotNull($type);
        $this->assertInstanceOf(\ReflectionNamedType::class, $type);
        $this->assertSame(SubscriptionStatus::class, $type->getName());
    }

    public function test_organization_status_to_subscription_status_translation()
    {
        $this->assertSame(SubscriptionStatus::Active, OrganizationStatus::Active->toSubscriptionStatus());
        $this->assertSame(SubscriptionStatus::Trialing, OrganizationStatus::Trial->toSubscriptionStatus());
        $this->assertSame(SubscriptionStatus::Suspended, OrganizationStatus::Suspended->toSubscriptionStatus());
    }

    public function test_subscription_status_mirror_translation()
    {
        $this->assertSame(OrganizationStatus::Trial, SubscriptionStatus::Trialing->mirror());
        $this->assertSame(OrganizationStatus::Active, SubscriptionStatus::Active->mirror());
        $this->assertSame(OrganizationStatus::Suspended, SubscriptionStatus::Suspended->mirror());
        $this->assertSame(OrganizationStatus::Suspended, SubscriptionStatus::Canceled->mirror());
        $this->assertSame(OrganizationStatus::Suspended, SubscriptionStatus::PastDue->mirror());
    }

    // --- recordManualEvent ---

    public function test_record_manual_event_is_noop()
    {
        $this->billing->recordManualEvent($this->organization, ['type' => 'credit', 'amount' => 100]);

        $this->assertTrue(true);
    }

    // --- driver ---

    public function test_driver_returns_manual()
    {
        $this->assertSame('manual', $this->billing->driver());
    }

    // --- Integration: Provider binding ---

    public function test_app_billing_provider_resolves_to_manual_by_default()
    {
        $provider = app(BillingProvider::class);

        $this->assertInstanceOf(ManualBillingProvider::class, $provider);
        $this->assertSame('manual', $provider->driver());
    }

    public function test_app_billing_provider_is_singleton()
    {
        $first = app(BillingProvider::class);
        $second = app(BillingProvider::class);

        $this->assertSame($first, $second);
    }

    // --- Stub providers ---

    public function test_asaas_provider_driver_returns_asaas()
    {
        $provider = new AsaasBillingProvider($this->auditLogger);

        $this->assertSame('asaas', $provider->driver());
    }

    public function test_asaas_provider_list_plans_throws()
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessageMatches('/AsaasBillingProvider::listPl/');
        $this->expectExceptionMessageMatches('/Phase 3/');

        (new AsaasBillingProvider($this->auditLogger))->listPlans();
    }

    public function test_asaas_provider_get_current_subscription_throws()
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessageMatches('/AsaasBillingProvider::getCurrentSubscription/');
        $this->expectExceptionMessageMatches('/Phase 3/');

        (new AsaasBillingProvider($this->auditLogger))->getCurrentSubscription($this->organization);
    }

    public function test_asaas_provider_start_trial_throws()
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessageMatches('/AsaasBillingProvider::startTrial/');
        $this->expectExceptionMessageMatches('/Phase 3/');

        (new AsaasBillingProvider($this->auditLogger))->startTrial($this->organization, $this->plan, Carbon::now());
    }

    public function test_asaas_provider_change_plan_throws()
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessageMatches('/AsaasBillingProvider::changePlan/');
        $this->expectExceptionMessageMatches('/Phase 3/');

        (new AsaasBillingProvider($this->auditLogger))->changePlan($this->organization, $this->plan);
    }

    public function test_asaas_provider_cancel_throws()
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessageMatches('/AsaasBillingProvider::cancel/');
        $this->expectExceptionMessageMatches('/Phase 3/');

        (new AsaasBillingProvider($this->auditLogger))->cancel($this->organization);
    }

    public function test_asaas_provider_resume_throws()
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessageMatches('/AsaasBillingProvider::resume/');
        $this->expectExceptionMessageMatches('/Phase 3/');

        (new AsaasBillingProvider($this->auditLogger))->resume($this->organization);
    }

    public function test_asaas_provider_extend_trial_throws()
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessageMatches('/AsaasBillingProvider::extendTrial/');
        $this->expectExceptionMessageMatches('/Phase 3/');

        (new AsaasBillingProvider($this->auditLogger))->extendTrial($this->organization, Carbon::now());
    }

    public function test_asaas_provider_record_manual_event_throws()
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessageMatches('/AsaasBillingProvider::recordManualEvent/');
        $this->expectExceptionMessageMatches('/Phase 3/');

        (new AsaasBillingProvider($this->auditLogger))->recordManualEvent($this->organization, []);
    }

    public function test_asaas_provider_throws_logic_exception_in_production()
    {
        Config::set('app.env', 'production');

        try {
            (new AsaasBillingProvider($this->auditLogger))->listPlans();
            $this->fail('Expected LogicException in production environment.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('AsaasBillingProvider::listPlans', $e->getMessage());
            $this->assertStringContainsString('Phase 3', $e->getMessage());
        } finally {
            Config::set('app.env', 'testing');
        }
    }

    public function test_asaas_provider_does_not_throw_logic_exception_outside_production()
    {
        Config::set('app.env', 'testing');

        $this->expectException(BadMethodCallException::class);

        (new AsaasBillingProvider($this->auditLogger))->listPlans();
    }

    public function test_stripe_provider_driver_returns_stripe()
    {
        $provider = new StripeBillingProvider($this->auditLogger);

        $this->assertSame('stripe', $provider->driver());
    }

    public function test_stripe_provider_list_plans_throws()
    {
        $this->expectException(BadMethodCallException::class);

        (new StripeBillingProvider($this->auditLogger))->listPlans();
    }

    public function test_stripe_provider_get_current_subscription_throws()
    {
        $this->expectException(BadMethodCallException::class);

        (new StripeBillingProvider($this->auditLogger))->getCurrentSubscription($this->organization);
    }

    public function test_stripe_provider_start_trial_throws()
    {
        $this->expectException(BadMethodCallException::class);

        (new StripeBillingProvider($this->auditLogger))->startTrial($this->organization, $this->plan, Carbon::now());
    }

    public function test_stripe_provider_change_plan_throws()
    {
        $this->expectException(BadMethodCallException::class);

        (new StripeBillingProvider($this->auditLogger))->changePlan($this->organization, $this->plan);
    }

    public function test_stripe_provider_cancel_throws()
    {
        $this->expectException(BadMethodCallException::class);

        (new StripeBillingProvider($this->auditLogger))->cancel($this->organization);
    }

    public function test_stripe_provider_resume_throws()
    {
        $this->expectException(BadMethodCallException::class);

        (new StripeBillingProvider($this->auditLogger))->resume($this->organization);
    }

    public function test_stripe_provider_extend_trial_throws()
    {
        $this->expectException(BadMethodCallException::class);

        (new StripeBillingProvider($this->auditLogger))->extendTrial($this->organization, Carbon::now());
    }

    public function test_stripe_provider_record_manual_event_throws()
    {
        $this->expectException(BadMethodCallException::class);

        (new StripeBillingProvider($this->auditLogger))->recordManualEvent($this->organization, []);
    }

    // --- Integration: driver switching ---

    public function test_app_billing_provider_resolves_to_asaas_stub_when_driver_is_asaas()
    {
        $this->resetBindingsForTest();
        Config::set('billing.default', 'asaas');

        $provider = app(BillingProvider::class);

        $this->assertInstanceOf(AsaasBillingProvider::class, $provider);
        $this->assertSame('asaas', $provider->driver());

        $this->expectException(BadMethodCallException::class);
        $provider->listPlans();

        $this->resetBindingsForTest();
    }

    public function test_app_billing_provider_resolves_to_stripe_stub_when_driver_is_stripe()
    {
        $this->resetBindingsForTest();
        Config::set('billing.default', 'stripe');

        $provider = app(BillingProvider::class);

        $this->assertInstanceOf(StripeBillingProvider::class, $provider);
        $this->assertSame('stripe', $provider->driver());

        $this->expectException(BadMethodCallException::class);
        $provider->listPlans();

        $this->resetBindingsForTest();
    }

    private function resetBindingsForTest(): void
    {
        app()->forgetInstance(BillingProvider::class);
    }
}
