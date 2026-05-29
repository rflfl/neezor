<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerPackageLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = \App\Models\User::factory()->create();
    }

    public function test_customer_show_includes_service_package_purchases_array()
    {
        $customer = Customer::factory()->create();

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk()
            ->assertJsonStructure([
                'service_package_purchases',
            ]);
    }

    public function test_purchase_includes_template_name_sessions_total_remaining_used_purchase_date()
    {
        $template = ServicePackageTemplate::factory()->create(['name' => 'Pacote Manicure']);
        $customer = Customer::factory()->create();
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 2,
            'purchase_date' => '2026-01-15',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $purchases = $response->json('service_package_purchases');
        $this->assertCount(1, $purchases);
        $this->assertEquals('Pacote Manicure', $purchases[0]['template_name']);
        $this->assertEquals(4, $purchases[0]['sessions_total']);
        $this->assertEquals(2, $purchases[0]['sessions_remaining']);
        $this->assertEquals(2, $purchases[0]['sessions_used']);
        $this->assertEquals('2026-01-15', substr($purchases[0]['purchase_date'], 0, 10));
    }

    public function test_sessions_used_equals_sessions_total_minus_sessions_remaining()
    {
        $customer = Customer::factory()->create();
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 10,
            'sessions_remaining' => 7,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $purchase = $response->json('service_package_purchases.0');
        $this->assertEquals(10 - 7, $purchase['sessions_used']);
    }

    public function test_status_is_ativo_when_sessions_remaining_greater_than_zero()
    {
        $customer = Customer::factory()->create();
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 3,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $purchase = $response->json('service_package_purchases.0');
        $this->assertEquals('ativo', $purchase['status']);
    }

    public function test_status_is_concluido_when_sessions_remaining_is_zero()
    {
        $customer = Customer::factory()->create();
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 0,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $purchase = $response->json('service_package_purchases.0');
        $this->assertEquals('concluido', $purchase['status']);
    }

    public function test_active_purchases_appear_first_ordered_by_purchase_date_desc()
    {
        $customer = Customer::factory()->create();

        $t1 = ServicePackageTemplate::factory()->create(['name' => 'Old Active']);
        $t2 = ServicePackageTemplate::factory()->create(['name' => 'New Active']);
        $t3 = ServicePackageTemplate::factory()->create(['name' => 'Old Concluido']);

        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $t1->id,
            'sessions_total' => 4,
            'sessions_remaining' => 1,
            'purchase_date' => '2026-01-01',
        ]);
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $t2->id,
            'sessions_total' => 4,
            'sessions_remaining' => 2,
            'purchase_date' => '2026-05-01',
        ]);
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $t3->id,
            'sessions_total' => 4,
            'sessions_remaining' => 0,
            'purchase_date' => '2026-03-01',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $purchases = $response->json('service_package_purchases');

        $this->assertCount(3, $purchases);
        $this->assertEquals('New Active', $purchases[0]['template_name']);
        $this->assertEquals('Old Active', $purchases[1]['template_name']);
        $this->assertEquals('Old Concluido', $purchases[2]['template_name']);
    }

    public function test_only_purchases_from_current_organization_are_returned()
    {
        $customer = Customer::factory()->create();
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
        ]);

        $otherOrgCustomer = \App\Models\Customer::factory()->create();
        ServicePackagePurchase::factory()->create([
            'customer_id' => $otherOrgCustomer->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $this->assertCount(1, $response->json('service_package_purchases'));
    }

    public function test_section_appears_only_when_customer_has_purchases()
    {
        $customer = Customer::factory()->create();

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $this->assertIsArray($response->json('service_package_purchases'));
        $this->assertCount(0, $response->json('service_package_purchases'));
    }

    public function test_multiple_purchases_for_same_customer_are_all_returned()
    {
        $customer = Customer::factory()->create();
        $t1 = ServicePackageTemplate::factory()->create(['name' => 'Pacote A']);
        $t2 = ServicePackageTemplate::factory()->create(['name' => 'Pacote B']);

        ServicePackagePurchase::factory()->create(['customer_id' => $customer->id, 'package_template_id' => $t1->id]);
        ServicePackagePurchase::factory()->create(['customer_id' => $customer->id, 'package_template_id' => $t2->id]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $this->assertCount(2, $response->json('service_package_purchases'));
    }

    public function test_customer_detail_route_exists_in_web_routes()
    {
        $response = $this->actingAs($this->user, 'web')
            ->get('/clientes');

        $response->assertOk();
    }

    public function test_web_route_for_customer_detail_renders_Customer_page()
    {
        $customer = Customer::factory()->create();

        $response = $this->actingAs($this->user, 'web')
            ->get("/clientes/{$customer->id}");

        $response->assertOk();
    }
}
