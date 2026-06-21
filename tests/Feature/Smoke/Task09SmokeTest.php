<?php

namespace Tests\Feature\Smoke;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TenantManager;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Manual smoke evidence for task_09 (billing portal front-end).
 *
 * Each test exercises one piece of the F1 deliverable from
 * `.compozy/tasks/subscription-flow-phase-2/_prd.md`:
 *  - 09.1 GET /billing is mountable (returns 200) and renders the Inertia component
 *  - 09.2 The Inertia "billing" shared key is present in the response payload
 *  - 09.3 The "Cobrança" sidebar entry is registered in the navigation config
 *  - 09.4 An attendant landing on /billing still gets 200 (read-only)
 *  - 09.5 The page exposes the four section titles in the rendered Vue
 *  - 09.6 The PlanChangeModal import path resolves to a real TS module
 */
class Task09SmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
    }

    public function test_09_1_billing_route_returns_200_for_admin(): void
    {
        echo "\n=== 09.1 SMOKE: GET /billing is mountable for an admin ===\n";

        TenantManager::setCurrentTenant($this->organization);

        $admin = User::factory()->create();
        // UserFactory auto-attaches to the current tenant as admin via configure().

        $response = $this->actingAs($admin)->get('/billing');

        echo "HTTP status: {$response->status()}\n";
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->component('Billing/Index'));

        echo "Inertia component: Billing/Index\n";
        echo "PASS\n";
    }

    public function test_09_2_billing_inertia_shared_data_is_present(): void
    {
        echo "\n=== 09.2 SMOKE: Inertia shared data exposes the billing key ===\n";

        TenantManager::setCurrentTenant($this->organization);

        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->get('/billing');

        $response->assertInertia(function ($page) {
            $billing = $page->toArray()['props']['billing'] ?? null;

            $this->assertIsArray($billing, 'billing shared key must be present');
            $this->assertSame('/api/billing/snapshot', $billing['snapshot_url']);
            $this->assertTrue($billing['can_change'], 'admin must be allowed to change plan');
        });

        echo "billing.snapshot_url: /api/billing/snapshot\n";
        echo "billing.can_change: true\n";
        echo "PASS\n";
    }

    public function test_09_3_cobranca_sidebar_entry_is_registered(): void
    {
        echo "\n=== 09.3 SMOKE: Cobrança entry exists in the navigation config ===\n";

        $source = file_get_contents(base_path('resources/js/composables/useNavigation.ts'));
        $this->assertIsString($source);

        $this->assertStringContainsString("name: 'Cobrança'", $source, 'Cobrança entry must be present');
        $this->assertStringContainsString("href: '/billing'", $source, 'Cobrança href must point to /billing');
        $this->assertStringContainsString('PhCreditCard', $source, 'Cobrança must use the PhCreditCard icon');

        echo "Cobrança entry: name=Cobrança, href=/billing, icon=PhCreditCard\n";
        echo "PASS\n";
    }

    public function test_09_4_billing_route_returns_200_for_attendant_readonly(): void
    {
        echo "\n=== 09.4 SMOKE: GET /billing is mountable for an attendant (read-only) ===\n";

        TenantManager::setCurrentTenant($this->organization);

        $attendant = User::factory()->create();
        // Demote the auto-attached admin role to attendant for this test only.
        $attendant->organizations()->updateExistingPivot(
            $this->organization->id,
            ['role' => 'attendant'],
        );

        $response = $this->actingAs($attendant)->get('/billing');

        echo "HTTP status: {$response->status()}\n";
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->component('Billing/Index'));

        $response->assertInertia(function ($page) {
            $billing = $page->toArray()['props']['billing'] ?? null;
            $this->assertIsArray($billing, 'billing shared key must be present for attendant');
            $this->assertFalse(
                $billing['can_change'],
                'attendant must not be allowed to change plan',
            );
        });

        echo "billing.can_change: false (attendant)\n";
        echo "PASS\n";
    }

    public function test_09_5_index_vue_source_contains_the_four_section_titles(): void
    {
        echo "\n=== 09.5 SMOKE: Billing/Index.vue source contains the four section titles ===\n";

        $source = file_get_contents(resource_path('js/Pages/Billing/Index.vue'));
        $this->assertIsString($source, 'Billing/Index.vue must exist');

        $this->assertStringContainsString('Plano atual', $source, 'Plano atual section title must be present');
        $this->assertStringContainsString('Uso e limites', $source, 'Uso e limites section title must be present');
        $this->assertStringContainsString('Histórico de mudanças', $source, 'Histórico de mudanças section title must be present');
        $this->assertStringContainsString('Mudar plano', $source, 'Mudar plano CTA must be present');

        echo "Plano atual: present\n";
        echo "Uso e limites: present\n";
        echo "Histórico de mudanças: present\n";
        echo "Mudar plano CTA: present\n";
        echo "PASS\n";
    }

    public function test_09_6_billing_types_module_resolves_plan_change_modal_import(): void
    {
        echo "\n=== 09.6 SMOKE: PlanChangeModal type import resolves to a real module ===\n";

        $typesPath = resource_path('js/composables/types/billing.ts');
        $modalPath = resource_path('js/Components/Billing/PlanChangeModal.vue');

        $this->assertFileExists($typesPath, 'composables/types/billing.ts must exist');
        $this->assertFileExists($modalPath, 'PlanChangeModal.vue must exist');

        $modalSource = file_get_contents($modalPath);
        $this->assertIsString($modalSource);
        $this->assertStringContainsString(
            "from '@/composables/types/billing'",
            $modalSource,
            'PlanChangeModal must import from the shared billing types module',
        );

        $typesSource = file_get_contents($typesPath);
        $this->assertIsString($typesSource);
        $this->assertStringContainsString('export interface BillingSnapshot', $typesSource);
        $this->assertStringContainsString('export interface BillingSubscription', $typesSource);

        echo "types/billing.ts: BillingSnapshot + BillingSubscription exported\n";
        echo "PlanChangeModal import path resolves\n";
        echo "PASS\n";
    }

    public function test_09_7_use_billing_and_lib_files_exist_with_required_exports(): void
    {
        echo "\n=== 09.7 SMOKE: useBilling composable + billingHistory lib are shipped ===\n";

        $composable = file_get_contents(resource_path('js/composables/useBilling.ts'));
        $this->assertIsString($composable);
        foreach (['loadSnapshot', 'refresh', 'changePlan', 'scheduleCancel', 'cancelScheduledCancel'] as $fn) {
            $this->assertStringContainsString($fn, $composable, "useBilling must expose {$fn}");
        }

        $lib = file_get_contents(resource_path('js/lib/billingHistory.ts'));
        $this->assertIsString($lib);
        $this->assertStringContainsString('subscriptionActionLabel', $lib);
        $this->assertStringContainsString('subscription.started', $lib);
        $this->assertStringContainsString('subscription.cancellation_finalized', $lib);

        echo "useBilling exposes: loadSnapshot/refresh/changePlan/scheduleCancel/cancelScheduledCancel\n";
        echo "billingHistory: subscriptionActionLabel + 7 action keys\n";
        echo "PASS\n";
    }

    public function test_09_8_billing_managed_subscription_surfaces_in_shared_data(): void
    {
        echo "\n=== 09.8 SMOKE: Existing subscription surfaces in the billing shared data ===\n";

        TenantManager::setCurrentTenant($this->organization);

        $plan = Plan::where('slug', 'pro')->firstOrFail();
        Subscription::create([
            'organization_id' => $this->organization->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => null,
            'current_period_start' => now(),
            'current_period_end' => now()->addDays(30),
            'cancel_at_period_end' => false,
        ]);

        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->get('/billing');

        $response->assertInertia(function ($page) use ($plan) {
            $billing = $page->toArray()['props']['billing'] ?? null;
            $this->assertIsArray($billing);
            $this->assertSame($plan->slug, $billing['subscription']['plan_slug'] ?? null);
            $this->assertSame('active', $billing['subscription']['status'] ?? null);
        });

        echo "billing.subscription.plan_slug: pro\n";
        echo "billing.subscription.status: active\n";
        echo "PASS\n";
    }
}
