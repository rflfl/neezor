<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Organization;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\ServicePackageUsage;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServicePackageModelsTest extends TestCase
{
    use RefreshDatabase;

    protected ?Organization $organization = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_service_package_template_has_correct_fillable_and_casts()
    {
        $template = ServicePackageTemplate::factory()->create([
            'name' => 'Pacote Manicure',
            'sessions_quantity' => 4,
            'price' => 120.00,
            'is_active' => true,
        ]);

        $this->assertEquals('Pacote Manicure', $template->name);
        $this->assertEquals(4, $template->sessions_quantity);
        $this->assertEquals('120.00', $template->price);
        $this->assertTrue($template->is_active);
    }

    public function test_service_package_template_auto_sets_organization_id()
    {
        $template = ServicePackageTemplate::factory()->create();

        $this->assertEquals($this->organization->id, $template->organization_id);
    }

    public function test_service_package_template_soft_delete_works()
    {
        $template = ServicePackageTemplate::factory()->create();

        $template->delete();

        $this->assertSoftDeleted('service_package_templates', ['id' => $template->id]);
        $this->assertNotNull(ServicePackageTemplate::withTrashed()->find($template->id));
    }

    public function test_service_package_template_has_purchases_relationship()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create(['package_template_id' => $template->id]);

        $this->assertTrue($template->purchases->contains($purchase));
    }

    public function test_service_package_purchase_has_correct_fillable_and_casts()
    {
        $purchase = ServicePackagePurchase::factory()->create([
            'sessions_total' => 4,
            'sessions_remaining' => 2,
        ]);

        $this->assertEquals(4, $purchase->sessions_total);
        $this->assertEquals(2, $purchase->sessions_remaining);
        $this->assertInstanceOf(\Illuminate\Support\Carbon::class, $purchase->purchase_date);
    }

    public function test_service_package_purchase_has_customer_relationship()
    {
        $purchase = ServicePackagePurchase::factory()->create();

        $this->assertInstanceOf(Customer::class, $purchase->customer);
    }

    public function test_service_package_purchase_has_template_relationship()
    {
        $purchase = ServicePackagePurchase::factory()->create();

        $this->assertInstanceOf(ServicePackageTemplate::class, $purchase->template);
    }

    public function test_service_package_purchase_has_usages_relationship()
    {
        $purchase = ServicePackagePurchase::factory()->create();
        $usage = ServicePackageUsage::factory()->create(['package_purchase_id' => $purchase->id]);

        $this->assertTrue($purchase->usages->contains($usage));
    }

    public function test_service_package_usage_has_correct_fillable_and_casts()
    {
        $usage = ServicePackageUsage::factory()->create();

        $this->assertInstanceOf(\Illuminate\Support\Carbon::class, $usage->used_at);
    }

    public function test_service_package_usage_has_purchase_relationship()
    {
        $purchase = ServicePackagePurchase::factory()->create();
        $usage = ServicePackageUsage::factory()->create(['package_purchase_id' => $purchase->id]);

        $this->assertInstanceOf(ServicePackagePurchase::class, $usage->purchase);
        $this->assertEquals($purchase->id, $usage->purchase->id);
    }

    public function test_factory_generates_valid_template()
    {
        $template = ServicePackageTemplate::factory()->create();

        $this->assertNotNull($template->name);
        $this->assertGreaterThanOrEqual(1, $template->sessions_quantity);
        $this->assertLessThanOrEqual(10, $template->sessions_quantity);
        $this->assertNotNull($template->price);
        $this->assertTrue($template->is_active);
    }

    public function test_factory_generates_valid_purchase()
    {
        $purchase = ServicePackagePurchase::factory()->create();

        $this->assertInstanceOf(Customer::class, $purchase->customer);
        $this->assertInstanceOf(ServicePackageTemplate::class, $purchase->template);
        $this->assertEquals($purchase->sessions_total, $purchase->sessions_remaining);
    }

    public function test_model_relations_chain_correctly()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create(['package_template_id' => $template->id]);
        $usage = ServicePackageUsage::factory()->create(['package_purchase_id' => $purchase->id]);

        $this->assertEquals($template->id, $purchase->template->id);
        $this->assertEquals($purchase->id, $usage->purchase->id);
    }
}
