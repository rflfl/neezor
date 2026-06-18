<?php

namespace Tests\Feature\Api;

use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ServicePackagePurchaseControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function index_returns_purchases_paginated_and_loads_relations()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();
        ServicePackagePurchase::factory()->count(5)->create([
            'organization_id' => $organization->id,
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
        ]);

        $response = $this->getJson('/api/service-package-purchases');

        $response->assertOk()
            ->assertJsonStructure(['data', 'current_page', 'per_page']);
        $this->assertCount(5, $response->json('data'));
        $response->assertJsonStructure([
            'data' => ['*' => ['customer', 'template']],
        ]);
    }

    #[Test]
    public function index_filters_by_customer_id()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $template = ServicePackageTemplate::factory()->create();
        $customerA = Customer::factory()->create();
        $customerB = Customer::factory()->create();

        ServicePackagePurchase::factory()->count(2)->create([
            'organization_id' => $organization->id,
            'customer_id' => $customerA->id,
            'package_template_id' => $template->id,
        ]);
        ServicePackagePurchase::factory()->count(3)->create([
            'organization_id' => $organization->id,
            'customer_id' => $customerB->id,
            'package_template_id' => $template->id,
        ]);

        $response = $this->getJson("/api/service-package-purchases?customer_id={$customerA->id}");

        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
        foreach ($response->json('data') as $row) {
            $this->assertEquals($customerA->id, $row['customer_id']);
        }
    }

    #[Test]
    public function index_filters_by_active()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();

        ServicePackagePurchase::factory()->count(2)->create([
            'organization_id' => $organization->id,
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);
        ServicePackagePurchase::factory()->count(3)->create([
            'organization_id' => $organization->id,
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 0,
        ]);

        $response = $this->getJson('/api/service-package-purchases?active=true');

        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
        foreach ($response->json('data') as $row) {
            $this->assertGreaterThan(0, $row['sessions_remaining']);
        }
    }

    #[Test]
    public function index_filters_by_customer_id_and_active_combined()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $template = ServicePackageTemplate::factory()->create();
        $customerA = Customer::factory()->create();
        $customerB = Customer::factory()->create();

        ServicePackagePurchase::factory()->count(2)->create([
            'organization_id' => $organization->id,
            'customer_id' => $customerA->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);
        ServicePackagePurchase::factory()->create([
            'organization_id' => $organization->id,
            'customer_id' => $customerA->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 0,
        ]);
        ServicePackagePurchase::factory()->count(2)->create([
            'organization_id' => $organization->id,
            'customer_id' => $customerB->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $response = $this->getJson("/api/service-package-purchases?customer_id={$customerA->id}&active=true");

        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
        foreach ($response->json('data') as $row) {
            $this->assertEquals($customerA->id, $row['customer_id']);
            $this->assertGreaterThan(0, $row['sessions_remaining']);
        }
    }

    #[Test]
    public function index_active_filter_excludes_zero_sessions_and_includes_one_session()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();

        ServicePackagePurchase::factory()->create([
            'organization_id' => $organization->id,
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 0,
        ]);
        ServicePackagePurchase::factory()->create([
            'organization_id' => $organization->id,
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 1,
        ]);
        ServicePackagePurchase::factory()->create([
            'organization_id' => $organization->id,
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 3,
        ]);

        $response = $this->getJson('/api/service-package-purchases?active=true');

        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
        foreach ($response->json('data') as $row) {
            $this->assertGreaterThan(0, $row['sessions_remaining']);
        }
    }

    #[Test]
    public function index_customer_id_filter_respects_multi_tenant_isolation()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $template = ServicePackageTemplate::factory()->create();
        $localCustomer = Customer::factory()->create();
        ServicePackagePurchase::factory()->count(2)->create([
            'organization_id' => $organization->id,
            'customer_id' => $localCustomer->id,
            'package_template_id' => $template->id,
        ]);

        $otherOrganization = Organization::factory()->create();
        $otherCustomer = Customer::factory()->create();
        ServicePackagePurchase::factory()->create([
            'organization_id' => $otherOrganization->id,
            'customer_id' => $otherCustomer->id,
            'package_template_id' => $template->id,
        ]);

        $response = $this->getJson("/api/service-package-purchases?customer_id={$otherCustomer->id}");

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    #[Test]
    public function store_creates_purchase_with_correct_sessions()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create([
            'is_active' => true,
            'sessions_quantity' => 4,
            'price' => 120.00,
        ]);
        CashRegister::factory()->openToday()->create(['expected_amount' => 0]);

        $response = $this->postJson('/api/service-package-purchases', [
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'payment_method' => 'pix',
        ]);

        $response->assertCreated();
        $this->assertEquals(4, $response->json('sessions_total'));
        $this->assertEquals(4, $response->json('sessions_remaining'));
    }

    #[Test]
    public function store_creates_cash_transaction_income()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['price' => 120.00]);
        CashRegister::factory()->openToday()->create();

        $this->postJson('/api/service-package-purchases', [
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'payment_method' => 'pix',
        ]);

        $this->assertDatabaseHas('cash_transactions', [
            'type' => 'income',
            'amount' => 120.00,
            'payment_method' => 'pix',
        ]);
    }

    #[Test]
    public function store_updates_cash_register_expected_amount()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['price' => 120.00]);
        $cashRegister = CashRegister::factory()->openToday()->create(['expected_amount' => 0]);

        $response = $this->postJson('/api/service-package-purchases', [
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'payment_method' => 'cash',
        ]);

        $response->assertCreated();
        $cashRegister->refresh();
        $this->assertEquals('120.00', $cashRegister->expected_amount);
    }

    #[Test]
    public function store_returns_422_when_no_open_cash_register()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['is_active' => true]);

        $response = $this->postJson('/api/service-package-purchases', [
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'payment_method' => 'pix',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('errors.cash_register.0', 'Não há caixa aberto');
    }

    #[Test]
    public function store_returns_403_for_non_admin_user()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $user->organizations()->updateExistingPivot($organization->id, ['role' => 'attendant']);
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['is_active' => true]);
        CashRegister::factory()->openToday()->create();

        $response = $this->postJson('/api/service-package-purchases', [
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'payment_method' => 'pix',
        ]);

        $response->assertForbidden();
    }

    #[Test]
    public function store_returns_422_for_inactive_template()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['is_active' => false]);
        CashRegister::factory()->openToday()->create();

        $response = $this->postJson('/api/service-package-purchases', [
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'payment_method' => 'pix',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['package_template_id']);
    }

    #[Test]
    public function store_returns_422_for_non_existent_customer()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $template = ServicePackageTemplate::factory()->create(['is_active' => true]);
        CashRegister::factory()->openToday()->create();

        $response = $this->postJson('/api/service-package-purchases', [
            'customer_id' => 99999,
            'package_template_id' => $template->id,
            'payment_method' => 'pix',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['customer_id']);
    }

    #[Test]
    public function store_returns_422_with_cash_register_state_when_no_open_register()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['is_active' => true]);

        $response = $this->postJson('/api/service-package-purchases', [
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'payment_method' => 'pix',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('cash_register_state.state', 'closed')
            ->assertJsonPath('errors.cash_register.0', 'Não há caixa aberto');
    }
}
