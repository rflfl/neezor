<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\Organization;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\ServicePackageUsage;
use App\Models\User;
use App\Services\PackageService;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PackageServiceTest extends TestCase
{
    use RefreshDatabase;

    protected ?Organization $organization = null;

    protected ?User $user = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($this->organization);
        $this->user = User::factory()->create();
    }

    public function test_get_active_purchase_returns_null_when_no_purchases()
    {
        $customer = Customer::factory()->create();

        $result = PackageService::getActivePurchaseForCustomer($customer);

        $this->assertNull($result);
    }

    public function test_get_active_purchase_returns_null_when_sessions_exhausted()
    {
        $customer = Customer::factory()->create();
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 0,
        ]);

        $result = PackageService::getActivePurchaseForCustomer($customer);

        $this->assertNull($result);
    }

    public function test_get_active_purchase_returns_purchase_with_most_sessions()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();

        $purchase1 = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 2,
        ]);

        $purchase2 = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 5,
        ]);

        $result = PackageService::getActivePurchaseForCustomer($customer);

        $this->assertEquals($purchase2->id, $result->id);
        $this->assertEquals(5, $result->sessions_remaining);
    }

    public function test_get_active_purchase_returns_only_current_organization_purchases()
    {
        $customer = Customer::factory()->create();

        $otherOrg = Organization::factory()->create();
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'organization_id' => $otherOrg->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $localPurchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $result = PackageService::getActivePurchaseForCustomer($customer);

        $this->assertEquals($localPurchase->id, $result->id);
    }

    public function test_sell_package_creates_purchase_with_correct_sessions()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create([
            'sessions_quantity' => 6,
        ]);

        $purchase = PackageService::sellPackage($customer, $template);

        $this->assertEquals($customer->id, $purchase->customer_id);
        $this->assertEquals($template->id, $purchase->package_template_id);
        $this->assertEquals(6, $purchase->sessions_total);
        $this->assertEquals(6, $purchase->sessions_remaining);
    }

    public function test_sell_package_sets_purchase_date_to_today()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();

        $purchase = PackageService::sellPackage($customer, $template);

        $this->assertEquals(now()->toDateString(), $purchase->purchase_date->toDateString());
    }

    public function test_sell_package_links_to_correct_customer_and_template()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();

        $purchase = PackageService::sellPackage($customer, $template);

        $this->assertInstanceOf(Customer::class, $purchase->customer);
        $this->assertInstanceOf(ServicePackageTemplate::class, $purchase->template);
        $this->assertEquals($customer->id, $purchase->customer->id);
        $this->assertEquals($template->id, $purchase->template->id);
    }

    public function test_use_session_decrements_sessions_remaining()
    {
        $purchase = ServicePackagePurchase::factory()->create([
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        PackageService::useSession($purchase);

        $purchase->refresh();
        $this->assertEquals(3, $purchase->sessions_remaining);
    }

    public function test_use_session_creates_usage_record()
    {
        $purchase = ServicePackagePurchase::factory()->create([
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);
        $appt = Appointment::factory()->create();

        $usage = PackageService::useSession($purchase, $appt->id);

        $this->assertInstanceOf(ServicePackageUsage::class, $usage);
        $this->assertEquals($purchase->id, $usage->package_purchase_id);
        $this->assertNotNull($usage->used_at);
    }

    public function test_use_session_creates_usage_with_appointment_link()
    {
        $appointment = Appointment::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $appointment->customer_id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $usage = PackageService::useSession($purchase, $appointment->id);

        $this->assertEquals($appointment->id, $usage->appointment_id);
        $this->assertNull($usage->daily_entry_id);
    }

    public function test_use_session_creates_usage_with_daily_entry_link()
    {
        $entry = DailyServiceEntry::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $entry->customer_id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $usage = PackageService::useSession($purchase, null, $entry->id);

        $this->assertNull($usage->appointment_id);
        $this->assertEquals($entry->id, $usage->daily_entry_id);
    }

    public function test_use_session_throws_exception_when_no_sessions()
    {
        $purchase = ServicePackagePurchase::factory()->create([
            'sessions_total' => 4,
            'sessions_remaining' => 0,
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Nenhuma sessão disponível neste pacote.');

        PackageService::useSession($purchase);
    }

    public function test_use_session_is_atomic()
    {
        $purchase = ServicePackagePurchase::factory()->create([
            'sessions_total' => 2,
            'sessions_remaining' => 2,
        ]);

        $appt1 = Appointment::factory()->create();
        $appt2 = Appointment::factory()->create();

        $usage1 = PackageService::useSession($purchase, $appt1->id);

        $purchase->refresh();
        $this->assertEquals($appt1->id, $usage1->appointment_id);
        $this->assertEquals(1, $purchase->sessions_remaining);

        $usage2 = PackageService::useSession($purchase, $appt2->id);

        $purchase->refresh();
        $this->assertEquals($appt2->id, $usage2->appointment_id);
        $this->assertEquals(0, $purchase->sessions_remaining);
    }
}
