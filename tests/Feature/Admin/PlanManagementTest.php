<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TenantManager;
use App\Support\Billing\PlanDefaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        TenantManager::clearCurrentTenant();

        $this->superAdmin = User::factory()->superAdmin()->create();
    }

    public function test_super_admin_can_set_features_and_trial_days_on_plan_create(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->postJson('/api/admin/billing/plans', [
                'slug' => 'test-plan',
                'name' => 'Test Plan',
                'price_cents' => 4990,
                'description' => 'A test plan',
                'features' => [
                    'max_customers' => 200,
                    'max_professionals' => 10,
                    'max_users' => 5,
                    'max_services' => 50,
                ],
                'trial_days' => 7,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $plan = Plan::where('slug', 'test-plan')->first();
        $this->assertNotNull($plan);
        $this->assertSame(7, $plan->trial_days);
        $this->assertSame(200, $plan->features->max_customers);
        $this->assertSame(10, $plan->features->max_professionals);
        $this->assertSame(5, $plan->features->max_users);
        $this->assertSame(50, $plan->features->max_services);
    }

    public function test_store_plan_rejects_non_integer_features_value(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson('/api/admin/billing/plans', [
                'slug' => 'test-plan',
                'name' => 'Test Plan',
                'price_cents' => 4990,
                'features' => [
                    'max_customers' => 'not-an-int',
                ],
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['features.max_customers']);
    }

    public function test_store_plan_rejects_negative_features_value(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson('/api/admin/billing/plans', [
                'slug' => 'test-plan',
                'name' => 'Test Plan',
                'price_cents' => 4990,
                'features' => [
                    'max_professionals' => -1,
                ],
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['features.max_professionals']);
    }

    public function test_store_plan_rejects_trial_days_below_minimum(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson('/api/admin/billing/plans', [
                'slug' => 'test-plan',
                'name' => 'Test Plan',
                'price_cents' => 4990,
                'trial_days' => 0,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['trial_days']);
    }

    public function test_store_plan_rejects_trial_days_above_maximum(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson('/api/admin/billing/plans', [
                'slug' => 'test-plan',
                'name' => 'Test Plan',
                'price_cents' => 4990,
                'trial_days' => 400,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['trial_days']);
    }

    public function test_super_admin_can_update_features_and_trial_days_on_plan_update(): void
    {
        $plan = Plan::factory()->create([
            'price_cents' => 4990,
            'trial_days' => 14,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'features' => [
                    'max_customers' => 500,
                    'max_professionals' => 25,
                ],
                'trial_days' => 30,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $plan->refresh();
        $this->assertSame(30, $plan->trial_days);
        $this->assertSame(500, $plan->features->max_customers);
        $this->assertSame(25, $plan->features->max_professionals);
    }

    public function test_update_plan_supports_partial_update_with_only_trial_days(): void
    {
        $plan = Plan::factory()->create([
            'price_cents' => 4990,
            'trial_days' => 14,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'trial_days' => 7,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $plan->refresh();
        $this->assertSame(7, $plan->trial_days);
        $this->assertSame(4990, $plan->price_cents);
    }

    public function test_update_plan_accepts_null_features_map(): void
    {
        $plan = Plan::factory()->create([
            'price_cents' => 4990,
            'features' => ['max_customers' => 100],
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'features' => null,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $plan->refresh();
        $this->assertNull($plan->features, 'Null features must round-trip through the AsArrayObject cast.');
    }

    public function test_store_plan_accepts_null_features_map(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->postJson('/api/admin/billing/plans', [
                'slug' => 'null-features-plan',
                'name' => 'Null Features Plan',
                'price_cents' => 4990,
                'features' => null,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $plan = Plan::where('slug', 'null-features-plan')->firstOrFail();
        $this->assertNull($plan->features, 'Null features must round-trip through the AsArrayObject cast.');
    }

    public function test_store_plan_falls_back_to_plan_defaults_trial_days_when_omitted(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->postJson('/api/admin/billing/plans', [
                'slug' => 'default-trial-plan',
                'name' => 'Default Trial Plan',
                'price_cents' => 4990,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $plan = Plan::where('slug', 'default-trial-plan')->firstOrFail();
        $this->assertSame(
            PlanDefaults::BASIC['trial_days'],
            $plan->trial_days,
            'Omitted trial_days must fall back to PlanDefaults::BASIC[\'trial_days\'], not a hardcoded literal.'
        );
    }

    public function test_update_plan_rejects_non_integer_features_value(): void
    {
        $plan = Plan::factory()->create([
            'price_cents' => 4990,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'features' => [
                    'max_services' => 'not-an-int',
                ],
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['features.max_services']);
    }

    public function test_store_plan_writes_create_audit_with_features_and_trial_days(): void
    {
        $features = [
            'max_customers' => 200,
            'max_professionals' => 10,
            'max_users' => 5,
            'max_services' => 50,
        ];

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->postJson('/api/admin/billing/plans', [
                'slug' => 'audit-create-plan',
                'name' => 'Audit Create Plan',
                'price_cents' => 4990,
                'features' => $features,
                'trial_days' => 7,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $plan = Plan::where('slug', 'audit-create-plan')->firstOrFail();
        $log = AuditLog::query()
            ->where('action', 'plan.create')
            ->where('target_type', Plan::class)
            ->where('target_id', $plan->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($plan->name, $log->metadata['name']);
        $this->assertSame(4990, $log->metadata['price_cents']);
        $this->assertSame($features, $log->metadata['features']);
        $this->assertSame(7, $log->metadata['trial_days']);
        $this->assertSame('audit-create-plan', $log->metadata['slug']);
        $this->assertSame($this->superAdmin->id, $log->actor_id);
    }

    public function test_update_plan_writes_audit_with_full_before_after_diff(): void
    {
        $plan = Plan::factory()->create([
            'name' => 'Old Name',
            'price_cents' => 1000,
            'features' => [
                'max_customers' => 100,
                'max_professionals' => 5,
                'max_users' => 3,
                'max_services' => 20,
            ],
            'trial_days' => 14,
        ]);

        $newFeatures = [
            'max_customers' => 500,
            'max_professionals' => 25,
            'max_users' => 10,
            'max_services' => 100,
        ];

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'name' => 'New Name',
                'price_cents' => 2000,
                'features' => $newFeatures,
                'trial_days' => 21,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $log = AuditLog::query()
            ->where('action', 'plan.update')
            ->where('target_type', Plan::class)
            ->where('target_id', $plan->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('Old Name', $log->metadata['before']['name']);
        $this->assertSame(1000, $log->metadata['before']['price_cents']);
        $this->assertSame(
            [
                'max_customers' => 100,
                'max_professionals' => 5,
                'max_users' => 3,
                'max_services' => 20,
            ],
            $log->metadata['before']['features']
        );
        $this->assertSame(14, $log->metadata['before']['trial_days']);

        $this->assertSame('New Name', $log->metadata['after']['name']);
        $this->assertSame(2000, $log->metadata['after']['price_cents']);
        $this->assertSame($newFeatures, $log->metadata['after']['features']);
        $this->assertSame(21, $log->metadata['after']['trial_days']);

        $this->assertSame($this->superAdmin->id, $log->actor_id);
    }

    public function test_update_plan_audit_records_features_change_when_price_unchanged(): void
    {
        $plan = Plan::factory()->create([
            'price_cents' => 4990,
            'features' => ['max_customers' => 100],
            'trial_days' => 14,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'features' => ['max_customers' => 5000],
                'trial_days' => 7,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $log = AuditLog::query()
            ->where('action', 'plan.update')
            ->where('target_type', Plan::class)
            ->where('target_id', $plan->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(
            ['max_customers' => 100],
            $log->metadata['before']['features']
        );
        $this->assertSame(
            ['max_customers' => 5000],
            $log->metadata['after']['features']
        );
        $this->assertSame(14, $log->metadata['before']['trial_days']);
        $this->assertSame(7, $log->metadata['after']['trial_days']);
    }

    public function test_rejected_plan_update_writes_audit_with_attempted_values(): void
    {
        $plan = Plan::factory()->create(['price_cents' => 1000]);

        $org = Organization::factory()->create();
        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        $totalMrr = $plan->price_cents;
        $threshold = (int) round($totalMrr * 0.10);
        $newPrice = 1000 + $threshold + 1;

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'price_cents' => $newPrice,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['price_cents']);
        $response->assertJsonFragment([
            'message' => 'Price change rejected: the MRR impact exceeds the configured threshold.',
        ]);

        $log = AuditLog::query()
            ->where('action', 'plan.update_rejected')
            ->where('target_type', Plan::class)
            ->where('target_id', $plan->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($this->superAdmin->id, $log->actor_id);
        $this->assertSame('mrr_threshold_exceeded', $log->metadata['reason']);
        $this->assertSame($newPrice, $log->metadata['attempted_price_cents']);
        $this->assertSame(1000, $log->metadata['current_price_cents']);
        $this->assertSame($threshold, $log->metadata['threshold_cents']);
        $this->assertSame(1, $log->metadata['active_subscriptions_count']);
        $this->assertSame(($newPrice - 1000) * 1, $log->metadata['impact_cents']);

        $plan->refresh();
        $this->assertSame(1000, $plan->price_cents, 'Rejected update must not mutate the plan.');

        $this->assertSame(
            0,
            AuditLog::query()
                ->where('action', 'plan.update')
                ->where('target_type', Plan::class)
                ->where('target_id', $plan->id)
                ->count(),
            'A rejected price change must not also produce a plan.update audit row.'
        );
    }

    public function test_successful_plan_update_does_not_write_rejection_audit(): void
    {
        $plan = Plan::factory()->create(['price_cents' => 4990]);

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'name' => 'Renamed Plan',
                'price_cents' => 5990,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $this->assertSame(
            0,
            AuditLog::query()
                ->where('action', 'plan.update_rejected')
                ->count(),
            'A successful update must not produce a plan.update_rejected audit row.'
        );

        $this->assertSame(
            1,
            AuditLog::query()
                ->where('action', 'plan.update')
                ->where('target_type', Plan::class)
                ->where('target_id', $plan->id)
                ->count()
        );
    }
}
