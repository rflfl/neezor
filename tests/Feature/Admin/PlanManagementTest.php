<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\User;
use App\Services\TenantManager;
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

    public function test_update_plan_rejects_null_features_map(): void
    {
        $plan = Plan::factory()->create([
            'price_cents' => 4990,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'features' => null,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['features']);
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
}
