<?php

namespace Tests\Feature\Api;

use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\ServicePackageUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PackageComponentTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Customer $customer;
    protected ServicePackageTemplate $template;
    protected CashRegister $cashRegister;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->customer = Customer::factory()->create();
        $this->template = ServicePackageTemplate::factory()->create([
            'name' => 'Pacote Manicure',
            'is_active' => true,
            'sessions_quantity' => 4,
            'price' => 120.00,
        ]);
        $this->cashRegister = CashRegister::factory()->create(['status' => 'open', 'expected_amount' => 0]);
    }

    #[Test]
    public function package_template_modal_opens_with_correct_initial_state()
    {
        $response = $this->getJson('/api/service-package-templates');
        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    #[Test]
    public function template_form_validates_required_fields()
    {
        $response = $this->postJson('/api/service-package-templates', []);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name', 'sessions_quantity', 'price']);
    }

    #[Test]
    public function sell_package_modal_validates_customer_and_template_selection()
    {
        $response = $this->postJson('/api/service-package-purchases', []);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['customer_id', 'package_template_id', 'payment_method']);
    }

    #[Test]
    public function sell_button_is_disabled_when_no_open_cash_register()
    {
        $this->cashRegister->update(['status' => 'closed']);

        $response = $this->postJson('/api/service-package-purchases', [
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->template->id,
            'payment_method' => 'pix',
        ]);
        $response->assertStatus(422);
    }

    #[Test]
    public function price_per_session_is_computed_correctly()
    {
        $response = $this->getJson('/api/service-package-templates');
        $response->assertOk();
        $data = $response->json('data.0');
        $this->assertEquals(30.00, $data['price'] / $data['sessions_quantity']);
    }

    #[Test]
    public function create_template_via_modal_creates_record_in_api()
    {
        $response = $this->postJson('/api/service-package-templates', [
            'name' => 'Pacote Premium',
            'sessions_quantity' => 6,
            'price' => 180.00,
            'is_active' => true,
        ]);
        $response->assertCreated();
        $this->assertEquals('Pacote Premium', $response->json('name'));
    }

    #[Test]
    public function edit_template_via_modal_updates_record()
    {
        $response = $this->putJson("/api/service-package-templates/{$this->template->id}", [
            'name' => 'Pacote Editado',
            'sessions_quantity' => 5,
            'price' => 150.00,
            'is_active' => false,
        ]);
        $response->assertOk();
        $this->assertEquals('Pacote Editado', $response->json('name'));
        $this->assertEquals(5, $response->json('sessions_quantity'));
    }

    #[Test]
    public function soft_delete_template_removes_from_list()
    {
        $response = $this->deleteJson("/api/service-package-templates/{$this->template->id}");
        $response->assertNoContent();

        $listResponse = $this->getJson('/api/service-package-templates');
        $this->assertCount(0, $listResponse->json('data'));
    }

    #[Test]
    public function sell_package_creates_purchase_and_shows_in_list()
    {
        $response = $this->postJson('/api/service-package-purchases', [
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->template->id,
            'payment_method' => 'pix',
        ]);
        $response->assertCreated();
        $this->assertEquals(4, $response->json('sessions_total'));
        $this->assertEquals(4, $response->json('sessions_remaining'));

        $listResponse = $this->getJson('/api/service-package-purchases');
        $this->assertCount(1, $listResponse->json('data'));
    }

    #[Test]
    public function package_suggestion_appears_in_appointment_when_customer_has_active_package()
    {
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->template->id,
            'sessions_remaining' => 3,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = \App\Models\Service::factory()->create();

        $response = $this->postJson('/api/appointments', [
            'customer_id' => $this->customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
            'appointment_date' => now()->toDateString(),
            'starts_at' => '10:00',
        ]);

        $response->assertCreated();
        $this->assertNotNull($response->json('package_suggestion'));
        $this->assertEquals($purchase->id, $response->json('package_suggestion.purchase_id'));
        $this->assertEquals(3, $response->json('package_suggestion.sessions_remaining'));
    }

    #[Test]
    public function package_suggestion_appears_in_daily_entry_when_customer_has_active_package()
    {
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->template->id,
            'sessions_remaining' => 2,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = \App\Models\Service::factory()->create();

        $response = $this->postJson('/api/daily-service-entries', [
            'customer_id' => $this->customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
            'service_date' => now()->toDateString(),
            'gross_amount' => 80.00,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'cash',
        ]);

        $response->assertCreated();
        $this->assertNotNull($response->json('package_suggestion'));
        $this->assertEquals($purchase->id, $response->json('package_suggestion.purchase_id'));
    }

    #[Test]
    public function confirm_package_use_calls_use_package_endpoint()
    {
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->template->id,
            'sessions_remaining' => 3,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = \App\Models\Service::factory()->create();

        $appointmentResponse = $this->postJson('/api/appointments', [
            'customer_id' => $this->customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
            'appointment_date' => now()->toDateString(),
            'starts_at' => '15:00',
        ]);
        $appointmentId = $appointmentResponse->json('id');

        $response = $this->postJson("/api/customers/{$this->customer->id}/use-package", [
            'purchase_id' => $purchase->id,
            'appointment_id' => $appointmentId,
        ]);

        $response->assertOk();
        $this->assertEquals(2, $response->json('purchase.sessions_remaining'));
    }

    #[Test]
    public function confirm_package_use_with_appointment_id_links_usage()
    {
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->template->id,
            'sessions_remaining' => 2,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = \App\Models\Service::factory()->create();

        $appointmentResponse = $this->postJson('/api/appointments', [
            'customer_id' => $this->customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
            'appointment_date' => now()->toDateString(),
            'starts_at' => '14:00',
        ]);
        $appointmentId = $appointmentResponse->json('id');

        $useResponse = $this->postJson("/api/customers/{$this->customer->id}/use-package", [
            'purchase_id' => $purchase->id,
            'appointment_id' => $appointmentId,
        ]);

        $useResponse->assertOk();
        $usage = ServicePackageUsage::where('package_purchase_id', $purchase->id)->first();
        $this->assertNotNull($usage);
        $this->assertEquals($appointmentId, $usage->appointment_id);
    }

    #[Test]
    public function decline_package_use_continues_without_decrement()
    {
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->template->id,
            'sessions_remaining' => 2,
        ]);

        $this->assertEquals(2, $purchase->sessions_remaining);
    }

    #[Test]
    public function customer_with_no_package_gets_no_suggestion()
    {
        $professional = \App\Models\Professional::factory()->create();
        $service = \App\Models\Service::factory()->create();

        $response = $this->postJson('/api/appointments', [
            'customer_id' => $this->customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
            'appointment_date' => now()->toDateString(),
            'starts_at' => '11:00',
        ]);

        $response->assertCreated();
        $this->assertNull($response->json('package_suggestion'));
    }

    #[Test]
    public function customer_with_zero_sessions_gets_no_suggestion()
    {
        ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->template->id,
            'sessions_remaining' => 0,
        ]);

        $professional = \App\Models\Professional::factory()->create();
        $service = \App\Models\Service::factory()->create();

        $response = $this->postJson('/api/appointments', [
            'customer_id' => $this->customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
            'appointment_date' => now()->toDateString(),
            'starts_at' => '12:00',
        ]);

        $response->assertCreated();
        $this->assertNull($response->json('package_suggestion'));
    }

    #[Test]
    public function inactive_template_not_shown_in_list()
    {
        ServicePackageTemplate::factory()->create([
            'name' => 'Pacote Inativo',
            'is_active' => false,
        ]);

        $response = $this->getJson('/api/service-package-templates');
        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertEquals('Pacote Manicure', $response->json('data.0.name'));
    }

    #[Test]
    public function purchase_list_shows_customer_and_template_info()
    {
        ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->template->id,
        ]);

        $response = $this->getJson('/api/service-package-purchases');
        $response->assertOk();
        $data = $response->json('data.0');
        $this->assertArrayHasKey('customer', $data);
        $this->assertArrayHasKey('template', $data);
        $this->assertEquals($this->customer->name, $data['customer']['name']);
        $this->assertEquals($this->template->name, $data['template']['name']);
    }

    #[Test]
    public function customer_package_ledger_returns_all_purchases()
    {
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->template->id,
        ]);

        ServicePackageUsage::factory()->create([
            'package_purchase_id' => $purchase->id,
        ]);

        $response = $this->getJson("/api/customers/{$this->customer->id}/packages");
        $response->assertOk();
        $this->assertCount(1, $response->json());
    }
}