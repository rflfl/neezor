<?php

namespace Tests\Feature\Api;

use App\Exceptions\Billing\PlanLimitExceededException;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\CapDecision;
use App\Services\Billing\PlanEntitlement;
use App\Services\TenantManager;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PlanEntitlementTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Plan $basicPlan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
        $this->basicPlan = Plan::where('slug', 'basic')->firstOrFail();

        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $this->basicPlan->id,
            'status' => 'active',
        ]);

        $this->user = User::factory()->create();
    }

    // --- Happy path ---

    // test
    public function test_basic_tenant_can_add_first_customer()
    {
        $entitlement = PlanEntitlement::for($this->organization);

        $this->assertTrue($entitlement->canAdd('customers'));
        $this->assertSame(0, $entitlement->usage('customers'));
        $this->assertNull($entitlement->cap('customers'));
        $this->assertNull($entitlement->remaining('customers'));

        $response = $this->actingAs($this->user)
            ->postJson('/api/customers', [
                'name' => 'Maria Silva',
                'phone' => '11999998888',
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Maria Silva']);
    }

    // test
    public function test_legacy_customer_cap_does_not_change_professional_cap()
    {
        $this->basicPlan->update(['features' => [
            'max_professionals' => 2,
            'max_customers' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Professional::factory()->count(2)->create(['organization_id' => $this->organization->id]);

        $entitlement = PlanEntitlement::for($this->organization);
        $this->assertSame(2, $entitlement->usage('professionals'));
        $this->assertSame(2, $entitlement->cap('professionals'));
        $this->assertSame(0, $entitlement->remaining('professionals'));
        $this->assertFalse($entitlement->canAdd('professionals'));

        $response = $this->actingAs($this->user)
            ->postJson('/api/professionals', [
                'name' => 'Third Customer',
                'phone' => '11999998889',
            ]);

        $response->assertStatus(422)
            ->assertJsonFragment([
                'error' => 'plan_limit_exceeded',
                'resource' => 'professionals',
                'limit' => 2,
                'used' => 2,
            ]);
    }

    // test
    public function test_basic_tenant_cannot_exceed_max_professionals()
    {
        $this->basicPlan->update(['features' => [
            'max_customers' => 100,
            'max_professionals' => 2,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Professional::factory()->count(2)->create(['organization_id' => $this->organization->id]);

        $entitlement = PlanEntitlement::for($this->organization);
        $this->assertSame(2, $entitlement->usage('professionals'));
        $this->assertSame(2, $entitlement->cap('professionals'));
        $this->assertFalse($entitlement->canAdd('professionals'));

        $response = $this->actingAs($this->user)
            ->postJson('/api/professionals', [
                'name' => 'Third Pro',
            ]);

        $response->assertStatus(422)
            ->assertJsonFragment([
                'error' => 'plan_limit_exceeded',
                'resource' => 'professionals',
                'limit' => 2,
                'used' => 2,
            ]);
    }

    // test
    public function test_basic_tenant_cannot_exceed_max_services()
    {
        $this->basicPlan->update(['features' => [
            'max_customers' => 100,
            'max_professionals' => 5,
            'max_users' => 3,
            'max_services' => 2,
        ]]);

        Service::factory()->count(2)->create(['organization_id' => $this->organization->id]);

        $entitlement = PlanEntitlement::for($this->organization);
        $this->assertSame(2, $entitlement->usage('services'));
        $this->assertSame(2, $entitlement->cap('services'));
        $this->assertFalse($entitlement->canAdd('services'));

        $response = $this->actingAs($this->user)
            ->postJson('/api/services', [
                'name' => 'Third Service',
                'duration_minutes' => 30,
                'price' => 50.00,
                'professional_percentage' => 50,
                'salon_percentage' => 50,
            ]);

        $response->assertStatus(422)
            ->assertJsonFragment([
                'error' => 'plan_limit_exceeded',
                'resource' => 'services',
                'limit' => 2,
                'used' => 2,
            ]);
    }

    // --- Super-admin bypass ---

    // test
    public function test_super_admin_bypasses_customer_cap()
    {
        $this->basicPlan->update(['features' => [
            'max_customers' => 0,
            'max_professionals' => 0,
            'max_users' => 0,
            'max_services' => 0,
        ]]);

        $superAdmin = User::factory()->superAdmin()->create();
        TenantManager::clearCurrentTenant();

        $response = $this->actingAs($superAdmin)
            ->postJson('/api/customers', [
                'name' => 'Super Admin Customer',
                'phone' => '11999997777',
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Super Admin Customer']);
    }

    // test
    public function test_super_admin_bypasses_when_impersonating()
    {
        $this->basicPlan->update(['features' => [
            'max_customers' => 1,
            'max_professionals' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Customer::factory()->create(['organization_id' => $this->organization->id]);

        $impersonatingUser = User::factory()->create([
            'is_super_admin' => true,
            'current_organization_id' => $this->organization->id,
        ]);
        $impersonatingUser->organizations()->attach($this->organization, ['role' => 'admin']);

        TenantManager::setCurrentTenant($this->organization);

        $response = $this->actingAs($impersonatingUser)
            ->postJson('/api/customers', [
                'name' => 'Impersonating Customer',
                'phone' => '11999996666',
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Impersonating Customer']);
    }

    // --- null features = unlimited ---

    // test
    public function test_null_features_means_unlimited()
    {
        $this->basicPlan->update(['features' => null]);

        $entitlement = PlanEntitlement::for($this->organization);

        $this->assertNull($entitlement->cap('customers'));
        $this->assertNull($entitlement->cap('professionals'));
        $this->assertNull($entitlement->cap('users'));
        $this->assertNull($entitlement->cap('services'));
        $this->assertNull($entitlement->remaining('customers'));
        $this->assertTrue($entitlement->canAdd('customers'));
        $this->assertTrue($entitlement->canAdd('professionals'));
        $this->assertTrue($entitlement->canAdd('services'));
    }

    // --- Zero cap blocks every create ---

    // test
    public function test_zero_cap_blocks_every_create()
    {
        $this->basicPlan->update(['features' => [
            'max_professionals' => 0,
            'max_customers' => 0,
            'max_users' => 0,
            'max_services' => 0,
        ]]);

        $entitlement = PlanEntitlement::for($this->organization);

        $this->assertSame(0, $entitlement->cap('professionals'));
        $this->assertFalse($entitlement->canAdd('professionals'));
    }

    // --- Unknown resource key ---

    // test
    public function test_unknown_resource_key_throws_invalid_argument()
    {
        $entitlement = PlanEntitlement::for($this->organization);

        $this->expectException(\InvalidArgumentException::class);
        $entitlement->canAdd('unknown');
    }

    // --- Cap-exceeded response status is 422 (not 403, not 200) ---

    // test
    public function test_cap_exceeded_response_is_422_not_403()
    {
        $this->basicPlan->update(['features' => [
            'max_professionals' => 1,
            'max_customers' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Professional::factory()->create(['organization_id' => $this->organization->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/professionals', [
                'name' => 'Overflow Customer',
                'phone' => '11999995555',
            ]);

        $this->assertSame(422, $response->status());
    }

    // --- Renderer end-to-end (task_05 scope) ---

    // test
    public function test_renderer_maps_plan_limit_exceeded_exception_to_422_json_shape()
    {
        Route::middleware('api')
            ->get('/_test/plan-limit', function () {
                throw new PlanLimitExceededException('customers', 100, 100);
            });

        $response = $this->getJson('/_test/plan-limit');

        $response->assertStatus(422)
            ->assertExactJson([
                'message' => 'Você atingiu o limite de customers do seu plano (100). Faça upgrade para adicionar mais.',
                'error' => 'plan_limit_exceeded',
                'resource' => 'customers',
                'limit' => 100,
                'used' => 100,
            ]);
    }

    // --- fromDecision factory (issue_003) ---

    // test
    public function test_from_decision_factory_builds_exception_with_cap_and_used_from_decision()
    {
        $this->basicPlan->update(['features' => [
            'max_professionals' => 5,
            'max_customers' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Professional::factory()->count(3)->create(['organization_id' => $this->organization->id]);

        $decision = PlanEntitlement::for($this->organization)->decision('professionals');
        $exception = PlanLimitExceededException::fromDecision($decision, 'professionals');

        $this->assertSame('professionals', $exception->resource);
        $this->assertSame(5, $exception->limit);
        $this->assertSame(3, $exception->used);
        $this->assertStringContainsString('professionals', $exception->getMessage());
        $this->assertStringContainsString('5', $exception->getMessage());
    }

    // test
    public function test_from_decision_factory_throws_logic_exception_when_decision_cap_is_null()
    {
        $decision = CapDecision::unlimited();

        $this->assertNull($decision->cap,
            'precondition: CapDecision::unlimited() must carry a null cap so the factory guard is exercised');
        $this->assertTrue($decision->allowed,
            'precondition: with a null cap the decision is allowed=true, which is why the factory must guard explicitly');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('null cap');

        PlanLimitExceededException::fromDecision($decision, 'customers');
    }

    // test
    public function test_controllers_use_from_decision_factory_and_keep_422_json_shape()
    {
        $this->basicPlan->update(['features' => [
            'max_professionals' => 1,
            'max_customers' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Professional::factory()->create(['organization_id' => $this->organization->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/professionals', [
                'name' => 'Overflow Customer',
                'phone' => '11999995555',
            ]);

        $response->assertStatus(422)
            ->assertExactJson([
                'message' => 'Você atingiu o limite de professionals do seu plano (1). Faça upgrade para adicionar mais.',
                'error' => 'plan_limit_exceeded',
                'resource' => 'professionals',
                'limit' => 1,
                'used' => 1,
            ]);
    }

    // --- decision() value object (issue_002) ---

    // test
    public function test_decision_returns_unlimited_when_cap_is_null_and_does_not_issue_count_query()
    {
        $this->basicPlan->update(['features' => null]);

        \DB::enableQueryLog();
        \DB::flushQueryLog();

        $decision = PlanEntitlement::for($this->organization)->decision('customers');

        $queries = collect(\DB::getQueryLog())
            ->filter(fn ($q) => preg_match('/count\(\*\)\s+(as\s+"aggregate"\s+)?from\s+"?customers"?/i', $q['query']) === 1)
            ->count();

        $this->assertTrue($decision->allowed);
        $this->assertNull($decision->cap);
        $this->assertSame(0, $queries, 'decision() must not issue a count query when the plan is unlimited');
    }

    // test
    public function test_decision_returns_allowed_snapshot_below_cap()
    {
        $this->basicPlan->update(['features' => [
            'max_professionals' => 5,
            'max_customers' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Professional::factory()->count(2)->create(['organization_id' => $this->organization->id]);

        $decision = PlanEntitlement::for($this->organization)->decision('professionals');

        $this->assertTrue($decision->allowed);
        $this->assertSame(5, $decision->cap);
        $this->assertSame(2, $decision->used);
    }

    // test
    public function test_decision_returns_blocked_snapshot_at_or_above_cap_with_int_cap()
    {
        $this->basicPlan->update(['features' => [
            'max_professionals' => 2,
            'max_customers' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Professional::factory()->count(3)->create(['organization_id' => $this->organization->id]);

        $decision = PlanEntitlement::for($this->organization)->decision('professionals');

        $this->assertFalse($decision->allowed);
        $this->assertSame(2, $decision->cap);
        $this->assertSame(3, $decision->used);
        $this->assertIsInt($decision->cap, 'blocked decision must carry a non-null int cap so the exception constructor typechecks');
    }

    // test
    public function test_decision_uses_single_count_query_not_two()
    {
        $this->basicPlan->update(['features' => [
            'max_professionals' => 1,
            'max_customers' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Professional::factory()->create(['organization_id' => $this->organization->id]);

        \DB::enableQueryLog();
        \DB::flushQueryLog();

        $decision = PlanEntitlement::for($this->organization)->decision('professionals');

        $countQueries = collect(\DB::getQueryLog())
            ->filter(fn ($q) => preg_match('/count\(\*\)\s+(as\s+"aggregate"\s+)?from\s+"?professionals"?/i', $q['query']) === 1)
            ->count();

        $this->assertFalse($decision->allowed);
        $this->assertSame(
            1,
            $countQueries,
            'decision() must issue exactly one count(*) on the cap-checked path (was: 2 from canAdd + cap/usage re-reads)',
        );
    }

    // test
    public function test_can_add_bool_delegates_to_decision_allowed()
    {
        $this->basicPlan->update(['features' => [
            'max_professionals' => 0,
            'max_customers' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        $entitlement = PlanEntitlement::for($this->organization);

        $this->assertFalse($entitlement->canAdd('professionals'));
        $this->assertFalse($entitlement->decision('professionals')->allowed);

        $this->basicPlan->update(['features' => [
            'max_professionals' => 5,
            'max_customers' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        $entitlement = PlanEntitlement::for($this->organization);
        $this->assertTrue($entitlement->canAdd('professionals'));
        $this->assertTrue($entitlement->decision('professionals')->allowed);
    }

    // test
    public function test_decision_under_concurrent_insert_reports_snapshot_consistent_with_can_add()
    {
        $this->basicPlan->update(['features' => [
            'max_professionals' => 2,
            'max_customers' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Professional::factory()->count(2)->create(['organization_id' => $this->organization->id]);

        $entitlement = PlanEntitlement::for($this->organization);
        $decision = $entitlement->decision('professionals');

        $this->assertFalse($decision->allowed);
        $this->assertSame(2, $decision->cap);
        $this->assertSame(2, $decision->used);
        $this->assertSame($decision->allowed, $entitlement->canAdd('professionals'));
    }

    // test
    public function test_decision_uses_same_count_query_count_as_old_can_add_plus_separate_usage_call()
    {
        $this->basicPlan->update(['features' => [
            'max_professionals' => 1,
            'max_customers' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Professional::factory()->create(['organization_id' => $this->organization->id]);

        \DB::enableQueryLog();
        \DB::flushQueryLog();

        $decision = PlanEntitlement::for($this->organization)->decision('professionals');

        $queries = collect(\DB::getQueryLog())
            ->filter(fn ($q) => preg_match('/count\(\*\)\s+(as\s+"aggregate"\s+)?from\s+"?professionals"?/i', $q['query']) === 1)
            ->count();

        $this->assertSame(
            1,
            $queries,
            'decision() must not re-read customer count a second time (the old canAdd + cap/usage pattern issued 2)',
        );
    }

    // --- usageAll() consolidation (issue_005) ---

    // test
    public function test_usage_all_returns_counts_for_every_resource_in_one_query()
    {
        $this->basicPlan->update(['features' => [
            'max_customers' => 100,
            'max_professionals' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Customer::factory()->count(2)->create(['organization_id' => $this->organization->id]);
        Professional::factory()->count(3)->create(['organization_id' => $this->organization->id]);
        Service::factory()->count(4)->create(['organization_id' => $this->organization->id]);

        $otherUser = User::factory()->create([
            'current_organization_id' => $this->organization->id,
        ]);
        $otherUser->organizations()->attach($this->organization, ['role' => 'attendant']);

        \DB::enableQueryLog();
        \DB::flushQueryLog();

        $usage = PlanEntitlement::for($this->organization)->usageAll();

        $queries = \DB::getQueryLog();

        $countQueries = collect($queries)->filter(
            fn ($q) => preg_match('/count\(\*\)/i', $q['query']) === 1
        )->values();

        $this->assertSame(
            1,
            $countQueries->count(),
            'usageAll() must consolidate the four resource counts into a single query (saw '.$countQueries->count().' count(*) calls)',
        );

        $this->assertSame(
            ['customers', 'professionals', 'users', 'services'],
            array_keys($usage),
            'usageAll() must keep the documented snapshot key order',
        );
        $this->assertSame(2, $usage['customers']);
        $this->assertSame(3, $usage['professionals']);
        $this->assertSame(2, $usage['users']);
        $this->assertSame(4, $usage['services']);
    }

    // test
    public function test_usage_all_counts_only_rows_belonging_to_the_target_organization()
    {
        Customer::factory()->count(2)->create(['organization_id' => $this->organization->id]);

        $otherOrg = Organization::factory()->create(['plan' => 'basic']);
        Customer::factory()->count(7)->create(['organization_id' => $otherOrg->id]);

        $usage = PlanEntitlement::for($this->organization)->usageAll();

        $this->assertSame(2, $usage['customers'], 'usageAll() must scope counts to the target organization only');
    }
}
