<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Organization;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ServicePackageRoutesTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $testOrg;

    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($this->testOrg);

        $this->adminUser = User::factory()->create();
    }

    #[Test]
    public function service_package_templates_routes_are_registered(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/service-package-templates');

        $response->assertOk();
    }

    #[Test]
    public function service_package_purchases_routes_are_registered(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/service-package-purchases');

        $response->assertOk();
    }

    #[Test]
    public function customer_packages_route_is_registered(): void
    {
        $customer = Customer::factory()->create();

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/customers/{$customer->id}/packages");

        $response->assertOk()
            ->assertJsonStructure(['packages']);
    }

    #[Test]
    public function customer_packages_returns_purchases(): void
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 2,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/customers/{$customer->id}/packages");

        $response->assertOk();
        $this->assertCount(1, $response->json('packages'));
        $this->assertEquals(2, $response->json('packages.0.sessions_remaining'));
        $this->assertEquals(2, $response->json('packages.0.sessions_used'));
    }

    #[Test]
    public function use_package_route_requires_auth(): void
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_remaining' => 2,
        ]);

        $response = $this->postJson("/api/customers/{$customer->id}/use-package", [
            'purchase_id' => $purchase->id,
            'daily_entry_id' => 999,
        ]);

        $response->assertUnauthorized();
    }

    #[Test]
    public function customer_show_includes_service_package_purchases(): void
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['name' => 'Pacote Teste']);
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 2,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk()
            ->assertJsonStructure([
                'name',
                'service_package_purchases' => [
                    '*' => [
                        'id',
                        'template_name',
                        'sessions_total',
                        'sessions_remaining',
                        'sessions_used',
                        'purchase_date',
                        'status',
                    ],
                ],
            ]);

        $this->assertEquals('Pacote Teste', $response->json('service_package_purchases.0.template_name'));
        $this->assertEquals(4, $response->json('service_package_purchases.0.sessions_total'));
        $this->assertEquals(2, $response->json('service_package_purchases.0.sessions_remaining'));
        $this->assertEquals(2, $response->json('service_package_purchases.0.sessions_used'));
        $this->assertEquals('ativo', $response->json('service_package_purchases.0.status'));
    }

    #[Test]
    public function customer_show_returns_concluded_status_for_empty_purchase(): void
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 0,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $this->assertEquals('concluido', $response->json('service_package_purchases.0.status'));
    }

    #[Test]
    public function customer_packages_returns_empty_for_no_purchases(): void
    {
        $customer = Customer::factory()->create();

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/customers/{$customer->id}/packages");

        $response->assertOk()
            ->assertJson(['packages' => []]);
    }

    #[Test]
    public function customer_show_returns_only_organization_purchases(): void
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();

        $otherOrg = Organization::factory()->create();
        $otherTemplate = ServicePackageTemplate::factory()->create(['organization_id' => $otherOrg->id]);
        ServicePackagePurchase::factory()->create([
            'organization_id' => $otherOrg->id,
            'customer_id' => $customer->id,
            'package_template_id' => $otherTemplate->id,
        ]);

        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $this->assertCount(1, $response->json('service_package_purchases'));
    }

    #[Test]
    public function active_purchases_appear_first_in_customer_packages(): void
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();

        $purchase1 = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_remaining' => 0,
            'purchase_date' => '2024-01-01',
        ]);

        $purchase2 = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_remaining' => 3,
            'purchase_date' => '2024-02-01',
        ]);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/customers/{$customer->id}/packages");

        $response->assertOk();
        $packages = $response->json('packages');
        $this->assertEquals($purchase2->id, $packages[0]['id']);
        $this->assertEquals($purchase1->id, $packages[1]['id']);
    }
}
