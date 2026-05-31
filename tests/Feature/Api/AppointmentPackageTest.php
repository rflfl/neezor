<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\ServicePackageUsage;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AppointmentPackageTest extends TestCase
{
    use RefreshDatabase;

    protected ?Organization $organization = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($this->organization);
        $this->user = User::factory()->create();
    }

    #[Test]
    public function create_appointment_for_customer_with_package_returns_suggestion()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['name' => 'Pacote Manicure']);
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 3,
        ]);
        $professional = Professional::factory()->create();
        $service = Service::factory()->create();

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
            ]);

        $response->assertCreated();
        $response->assertJsonPath('package_suggestion.purchase_id', fn ($id) => $id !== null);
        $response->assertJsonPath('package_suggestion.template_name', 'Pacote Manicure');
        $response->assertJsonPath('package_suggestion.sessions_remaining', 3);
    }

    #[Test]
    public function create_appointment_for_customer_without_package_returns_null_suggestion()
    {
        $customer = Customer::factory()->create();
        $professional = Professional::factory()->create();
        $service = Service::factory()->create();

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
            ]);

        $response->assertCreated();
        $this->assertNull($response->json('package_suggestion'));
    }

    #[Test]
    public function create_appointment_for_customer_with_expired_package_returns_null_suggestion()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 0,
        ]);
        $professional = Professional::factory()->create();
        $service = Service::factory()->create();

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
            ]);

        $response->assertCreated();
        $this->assertNull($response->json('package_suggestion'));
    }

    #[Test]
    public function create_appointment_suggests_package_with_most_sessions_remaining()
    {
        $customer = Customer::factory()->create();
        $templateA = ServicePackageTemplate::factory()->create(['name' => 'Pacote A']);
        $templateB = ServicePackageTemplate::factory()->create(['name' => 'Pacote B']);
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $templateA->id,
            'sessions_total' => 4,
            'sessions_remaining' => 2,
        ]);
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $templateB->id,
            'sessions_total' => 6,
            'sessions_remaining' => 5,
        ]);
        $professional = Professional::factory()->create();
        $service = Service::factory()->create();

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
            ]);

        $response->assertCreated();
        $response->assertJsonPath('package_suggestion.template_name', 'Pacote B');
        $response->assertJsonPath('package_suggestion.sessions_remaining', 5);
    }

    #[Test]
    public function confirm_package_use_decrements_counter()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);
        $professional = Professional::factory()->create();
        $service = Service::factory()->create();

        $appointment = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
            ]);

        $purchaseId = $appointment->json('package_suggestion.purchase_id');
        $appointmentId = $appointment->json('id');

        $response = $this->postJson("/api/customers/{$customer->id}/use-package", [
            'purchase_id' => $purchaseId,
            'appointment_id' => $appointmentId,
        ]);

        $response->assertOk();
        $response->assertJsonPath('purchase.sessions_remaining', 3);

        $purchase->refresh();
        $this->assertEquals(3, $purchase->sessions_remaining);
    }

    #[Test]
    public function confirm_package_use_creates_usage_record()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);
        $professional = Professional::factory()->create();
        $service = Service::factory()->create();

        $appointment = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
            ]);

        $purchaseId = $appointment->json('package_suggestion.purchase_id');
        $appointmentId = $appointment->json('id');

        $this->postJson("/api/customers/{$customer->id}/use-package", [
            'purchase_id' => $purchaseId,
            'appointment_id' => $appointmentId,
        ]);

        $this->assertDatabaseHas('service_package_usages', [
            'package_purchase_id' => $purchaseId,
            'appointment_id' => $appointmentId,
        ]);
    }

    #[Test]
    public function decline_package_use_leaves_counter_unchanged()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);
        $professional = Professional::factory()->create();
        $service = Service::factory()->create();

        $appointment = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
            ]);

        $purchase->refresh();
        $this->assertEquals(4, $purchase->sessions_remaining);
    }

    #[Test]
    public function daily_service_entry_for_customer_with_package_returns_suggestion()
    {
        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['name' => 'Pacote Escova']);
        ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 8,
            'sessions_remaining' => 5,
        ]);
        $professional = Professional::factory()->create();
        $service = Service::factory()->create();

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', [
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'service_date' => now()->format('Y-m-d'),
                'gross_amount' => 60.00,
                'professional_percentage' => 40,
                'payment_status' => 'pending',
            ]);

        $response->assertCreated();
        $response->assertJsonPath('package_suggestion.purchase_id', fn ($id) => $id !== null);
        $response->assertJsonPath('package_suggestion.template_name', 'Pacote Escova');
        $response->assertJsonPath('package_suggestion.sessions_remaining', 5);
    }

    #[Test]
    public function daily_service_entry_for_customer_without_package_returns_null_suggestion()
    {
        $customer = Customer::factory()->create();
        $professional = Professional::factory()->create();
        $service = Service::factory()->create();

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', [
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'service_date' => now()->format('Y-m-d'),
                'gross_amount' => 60.00,
                'professional_percentage' => 40,
                'payment_status' => 'pending',
            ]);

        $response->assertCreated();
        $this->assertNull($response->json('package_suggestion'));
    }

    #[Test]
    public function multi_tenant_isolation_templates_not_accessible_from_other_org()
    {
        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);
        ServicePackageTemplate::factory()->create(['name' => 'Other Org Template']);

        TenantManager::setCurrentTenant($this->organization);
        $response = $this->actingAs($this->user)->getJson('/api/service-package-templates');
        $response->assertOk();
        $names = collect($response->json('data'))->pluck('name')->toArray();
        $this->assertNotContains('Other Org Template', $names);
    }

    #[Test]
    public function multi_tenant_isolation_purchases_not_accessible_from_other_org()
    {
        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);
        $otherTemplate = ServicePackageTemplate::factory()->create();
        $customer = Customer::factory()->create();
        $otherPurchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $otherTemplate->id,
        ]);

        TenantManager::setCurrentTenant($this->organization);

        $response = $this->actingAs($this->user)->getJson('/api/service-package-purchases');
        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->toArray();
        $this->assertNotContains($otherPurchase->id, $ids);
    }
}