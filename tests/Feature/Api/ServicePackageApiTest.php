<?php

namespace Tests\Feature\Api;

use App\Models\CashRegister;
use App\Models\CashTransaction;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\ServicePackageUsage;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ServicePackageApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    #[Test]
    public function list_templates_returns_only_active_templates()
    {
        ServicePackageTemplate::factory()->create(['is_active' => true]);
        ServicePackageTemplate::factory()->create(['is_active' => false]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/service-package-templates');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    #[Test]
    public function list_templates_returns_templates_ordered_by_name()
    {
        ServicePackageTemplate::factory()->create(['name' => 'Zebra Package']);
        ServicePackageTemplate::factory()->create(['name' => 'Alpha Package']);

        $response = $this->actingAs($this->user)
            ->getJson('/api/service-package-templates');

        $response->assertOk();
        $names = collect($response->json('data'))->pluck('name')->toArray();
        $this->assertEquals(['Alpha Package', 'Zebra Package'], $names);
    }

    #[Test]
    public function create_template_with_valid_data()
    {
        $data = [
            'name' => 'Pacote Manicure',
            'sessions_quantity' => 4,
            'price' => 100.00,
            'is_active' => true,
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/service-package-templates', $data);

        $response->assertCreated();
        $this->assertDatabaseHas('service_package_templates', [
            'name' => 'Pacote Manicure',
            'sessions_quantity' => 4,
        ]);
    }

    #[Test]
    public function create_template_requires_name()
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/service-package-templates', [
                'sessions_quantity' => 4,
                'price' => 100,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    #[Test]
    public function create_template_requires_positive_sessions()
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/service-package-templates', [
                'name' => 'Test',
                'sessions_quantity' => 0,
                'price' => 100,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['sessions_quantity']);
    }

    #[Test]
    public function create_template_requires_non_negative_price()
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/service-package-templates', [
                'name' => 'Test',
                'sessions_quantity' => 4,
                'price' => -10,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['price']);
    }

    #[Test]
    public function update_template()
    {
        $template = ServicePackageTemplate::factory()->create(['name' => 'Old Name']);

        $response = $this->actingAs($this->user)
            ->putJson("/api/service-package-templates/{$template->id}", [
                'name' => 'New Name',
                'sessions_quantity' => 8,
            ]);

        $response->assertOk()
            ->assertJsonPath('name', 'New Name')
            ->assertJsonPath('sessions_quantity', 8);
    }

    #[Test]
    public function delete_template_soft_deletes()
    {
        $template = ServicePackageTemplate::factory()->create();

        $this->actingAs($this->user)
            ->deleteJson("/api/service-package-templates/{$template->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('service_package_templates', ['id' => $template->id]);
    }

    #[Test]
    public function sell_package_creates_purchase_with_correct_sessions()
    {
        $cashRegister = CashRegister::factory()->create(['status' => 'open']);
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create([
            'sessions_quantity' => 6,
            'price' => 150.00,
            'name' => 'Pacote Cabelo',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/service-package-purchases', [
                'customer_id' => $customer->id,
                'package_template_id' => $template->id,
                'payment_method' => 'pix',
            ]);

        $response->assertCreated();
        $response->assertJsonPath('sessions_total', 6);
        $response->assertJsonPath('sessions_remaining', 6);
        $response->assertJsonPath('package_template_id', $template->id);

        $this->assertDatabaseHas('service_package_purchases', [
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 6,
            'sessions_remaining' => 6,
        ]);
    }

    #[Test]
    public function sell_package_creates_cash_transaction()
    {
        $cashRegister = CashRegister::factory()->create([
            'status' => 'open',
            'expected_amount' => 0,
        ]);
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create([
            'sessions_quantity' => 4,
            'price' => 200.00,
            'name' => 'Pacote Beauty',
        ]);

        $this->actingAs($this->user)
            ->postJson('/api/service-package-purchases', [
                'customer_id' => $customer->id,
                'package_template_id' => $template->id,
                'payment_method' => 'cash',
            ]);

        $this->assertDatabaseHas('cash_transactions', [
            'cash_register_id' => $cashRegister->id,
            'type' => 'income',
            'amount' => 200.00,
            'payment_method' => 'cash',
            'description' => 'Venda de pacote: Pacote Beauty',
        ]);

        $cashRegister->refresh();
        $this->assertEquals(200.00, $cashRegister->expected_amount);
    }

    #[Test]
    public function sell_package_without_open_cash_register_returns_422()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();

        $response = $this->actingAs($this->user)
            ->postJson('/api/service-package-purchases', [
                'customer_id' => $customer->id,
                'package_template_id' => $template->id,
                'payment_method' => 'pix',
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Não há caixa aberto. Abra o caixa primeiro.')
            ->assertJsonPath('errors.cash_register.0', 'Não há caixa aberto');
    }

    #[Test]
    public function sell_package_requires_valid_customer()
    {
        $template = ServicePackageTemplate::factory()->create();

        $response = $this->actingAs($this->user)
            ->postJson('/api/service-package-purchases', [
                'customer_id' => 9999,
                'package_template_id' => $template->id,
                'payment_method' => 'pix',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id']);
    }

    #[Test]
    public function sell_package_requires_valid_template()
    {
        $customer = Customer::factory()->create();

        $response = $this->actingAs($this->user)
            ->postJson('/api/service-package-purchases', [
                'customer_id' => $customer->id,
                'package_template_id' => 9999,
                'payment_method' => 'pix',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['package_template_id']);
    }

    #[Test]
    public function sell_package_requires_active_template()
    {
        $customer = Customer::factory()->create();
        $inactiveTemplate = ServicePackageTemplate::factory()->create(['is_active' => false]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/service-package-purchases', [
                'customer_id' => $customer->id,
                'package_template_id' => $inactiveTemplate->id,
                'payment_method' => 'pix',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['package_template_id']);
    }

    #[Test]
    public function sell_package_requires_payment_method()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();

        $response = $this->actingAs($this->user)
            ->postJson('/api/service-package-purchases', [
                'customer_id' => $customer->id,
                'package_template_id' => $template->id,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['payment_method']);
    }

    #[Test]
    public function customer_package_ledger_returns_all_purchases()
    {
        $customer = Customer::factory()->create();
        $template1 = ServicePackageTemplate::factory()->create(['name' => 'Pacote A']);
        $template2 = ServicePackageTemplate::factory()->create(['name' => 'Pacote B']);

        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template1->id,
            'sessions_total' => 4,
            'sessions_remaining' => 2,
        ]);
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template2->id,
            'sessions_total' => 6,
            'sessions_remaining' => 6,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}/packages");

        $response->assertOk();
        $packages = $response->json('packages');
        $this->assertCount(2, $packages);
    }

    #[Test]
    public function customer_package_ledger_includes_sessions_used()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['name' => 'Pacote C']);
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 1,
        ]);
        ServicePackageUsage::factory()->create(['package_purchase_id' => $purchase->id]);
        ServicePackageUsage::factory()->create(['package_purchase_id' => $purchase->id]);
        ServicePackageUsage::factory()->create(['package_purchase_id' => $purchase->id]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}/packages");

        $response->assertOk();
        $package = $response->json('packages.0');
        $this->assertEquals(4, $package['sessions_total']);
        $this->assertEquals(1, $package['sessions_remaining']);
        $this->assertEquals(3, $package['sessions_used']);
        $this->assertEquals('ativo', $package['status']);
    }

    #[Test]
    public function customer_package_ledger_shows_concluded_status_when_no_sessions_remaining()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 0,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}/packages");

        $response->assertOk();
        $this->assertEquals('concluido', $response->json('packages.0.status'));
    }

    #[Test]
    public function list_purchases_returns_all_purchases()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();
        ServicePackagePurchase::factory()->count(3)->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/service-package-purchases');

        $response->assertOk();
        $this->assertCount(3, $response->json('data'));
    }

    #[Test]
    public function templates_from_other_organization_are_not_accessible()
    {
        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);
        $otherTemplate = ServicePackageTemplate::factory()->create(['name' => 'Other Org Template']);
        TenantManager::setCurrentTenant($this->organization);

        $response = $this->actingAs($this->user)
            ->getJson('/api/service-package-templates');

        $response->assertOk();
        $names = collect($response->json('data'))->pluck('name')->toArray();
        $this->assertNotContains('Other Org Template', $names);
    }

    #[Test]
    public function purchases_from_other_organization_are_not_accessible()
    {
        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);
        $otherTemplate = ServicePackageTemplate::factory()->create();
        $otherPurchase = ServicePackagePurchase::factory()->create([
            'package_template_id' => $otherTemplate->id,
        ]);
        TenantManager::setCurrentTenant($this->organization);

        $response = $this->actingAs($this->user)
            ->getJson('/api/service-package-purchases');

        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->toArray();
        $this->assertNotContains($otherPurchase->id, $ids);
    }

    #[Test]
    public function show_template_returns_template_details()
    {
        $template = ServicePackageTemplate::factory()->create(['name' => 'Detailed Template']);

        $response = $this->actingAs($this->user)
            ->getJson("/api/service-package-templates/{$template->id}");

        $response->assertOk()
            ->assertJsonPath('name', 'Detailed Template');
    }
}