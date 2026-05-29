<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\ServicePackageUsage;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UsePackageSessionControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function use_package_decrements_sessions_remaining()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = Service::factory()->create();

        $appointment = Appointment::factory()->create([
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
        ]);

        $response = $this->postJson("/api/customers/{$customer->id}/use-package", [
            'purchase_id' => $purchase->id,
            'appointment_id' => $appointment->id,
        ]);

        $response->assertOk();

        $purchase->refresh();
        $this->assertEquals(3, $purchase->sessions_remaining);
    }

    #[Test]
    public function use_package_creates_service_package_usage_record()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = Service::factory()->create();

        $appointment = Appointment::factory()->create([
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
        ]);

        $this->postJson("/api/customers/{$customer->id}/use-package", [
            'purchase_id' => $purchase->id,
            'appointment_id' => $appointment->id,
        ]);

        $this->assertDatabaseHas('service_package_usages', [
            'package_purchase_id' => $purchase->id,
            'appointment_id' => $appointment->id,
        ]);
    }

    #[Test]
    public function use_package_returns_422_when_sessions_remaining_is_zero()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 0,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = Service::factory()->create();

        $appointment = Appointment::factory()->create([
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
        ]);

        $response = $this->postJson("/api/customers/{$customer->id}/use-package", [
            'purchase_id' => $purchase->id,
            'appointment_id' => $appointment->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Sem sessões disponíveis neste pacote');
    }

    #[Test]
    public function use_package_returns_404_for_purchase_from_other_organization()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = Service::factory()->create();

        $appointment = Appointment::factory()->create([
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
        ]);

        $otherOrganization = Organization::factory()->create();
        $otherPurchase = ServicePackagePurchase::factory()->create([
            'organization_id' => $otherOrganization->id,
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $response = $this->postJson("/api/customers/{$customer->id}/use-package", [
            'purchase_id' => $otherPurchase->id,
            'appointment_id' => $appointment->id,
        ]);

        $response->assertNotFound();
    }

    #[Test]
    public function use_package_links_usage_to_appointment_when_provided()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = Service::factory()->create();

        $appointment = Appointment::factory()->create([
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
        ]);

        $response = $this->postJson("/api/customers/{$customer->id}/use-package", [
            'purchase_id' => $purchase->id,
            'appointment_id' => $appointment->id,
        ]);

        $response->assertOk();

        $usage = ServicePackageUsage::where('package_purchase_id', $purchase->id)
            ->where('appointment_id', $appointment->id)
            ->first();

        $this->assertNotNull($usage);
        $this->assertNull($usage->daily_entry_id);
    }

    #[Test]
    public function use_package_links_usage_to_daily_entry_when_provided()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = Service::factory()->create(['price' => 50]);

        $dailyEntry = DailyServiceEntry::factory()->create([
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
        ]);

        $response = $this->postJson("/api/customers/{$customer->id}/use-package", [
            'purchase_id' => $purchase->id,
            'daily_entry_id' => $dailyEntry->id,
        ]);

        $response->assertOk();

        $usage = ServicePackageUsage::where('package_purchase_id', $purchase->id)
            ->where('daily_entry_id', $dailyEntry->id)
            ->first();

        $this->assertNotNull($usage);
        $this->assertNull($usage->appointment_id);
    }

    #[Test]
    public function use_package_response_includes_updated_purchase_info()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['name' => 'Pacote Manicure']);

        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = Service::factory()->create();

        $appointment = Appointment::factory()->create([
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
        ]);

        $response = $this->postJson("/api/customers/{$customer->id}/use-package", [
            'purchase_id' => $purchase->id,
            'appointment_id' => $appointment->id,
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'message',
                'usage_id',
                'purchase' => [
                    'id',
                    'sessions_remaining',
                    'sessions_total',
                    'template_name',
                ],
            ])
            ->assertJsonPath('purchase.sessions_remaining', 3)
            ->assertJsonPath('purchase.sessions_total', 4)
            ->assertJsonPath('purchase.template_name', 'Pacote Manicure');
    }

    #[Test]
    public function use_package_can_be_called_by_attendant()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $user->organizations()->updateExistingPivot($organization->id, ['role' => 'attendant']);
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = Service::factory()->create();

        $appointment = Appointment::factory()->create([
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
        ]);

        $response = $this->postJson("/api/customers/{$customer->id}/use-package", [
            'purchase_id' => $purchase->id,
            'appointment_id' => $appointment->id,
        ]);

        $response->assertOk();

        $purchase->refresh();
        $this->assertEquals(3, $purchase->sessions_remaining);
    }

    #[Test]
    public function use_package_returns_422_when_neither_appointment_nor_daily_entry_provided()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $customer->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $this->postJson("/api/customers/{$customer->id}/use-package", [
            'purchase_id' => $purchase->id,
        ])->assertStatus(422);
    }

    #[Test]
    public function use_package_returns_422_when_purchase_id_missing()
    {
        $organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($organization);

        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create();
        $professional = \App\Models\Professional::factory()->create();
        $service = Service::factory()->create();

        $appointment = Appointment::factory()->create([
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
        ]);

        $this->postJson("/api/customers/{$customer->id}/use-package", [
            'appointment_id' => $appointment->id,
        ])->assertStatus(422);
    }
}
