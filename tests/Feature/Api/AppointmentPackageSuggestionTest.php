<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentPackageSuggestionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Customer $customer;

    protected Professional $professional;

    protected Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->customer = Customer::factory()->create();
        $this->professional = Professional::factory()->create();
        $this->service = Service::factory()->create([
            'price' => 100,
            'professional_percentage' => 40,
            'salon_percentage' => 60,
            'duration_minutes' => 60,
        ]);
    }

    public function test_appointment_returns_package_suggestion_when_customer_has_active_package()
    {
        $template = ServicePackageTemplate::factory()->create(['name' => 'Pacote Manicure']);
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 2,
        ]);

        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => today()->format('Y-m-d'),
            'starts_at' => '10:00',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $data);

        $response->assertCreated();
        $this->assertNotNull($response->json('package_suggestion'));
        $this->assertEquals($purchase->id, $response->json('package_suggestion.purchase_id'));
        $this->assertEquals('Pacote Manicure', $response->json('package_suggestion.template_name'));
        $this->assertEquals(2, $response->json('package_suggestion.sessions_remaining'));
    }

    public function test_appointment_returns_null_package_suggestion_when_customer_has_no_package()
    {
        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => today()->format('Y-m-d'),
            'starts_at' => '10:00',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $data);

        $response->assertCreated();
        $this->assertNull($response->json('package_suggestion'));
    }

    public function test_appointment_returns_null_package_suggestion_when_all_sessions_used()
    {
        $template = ServicePackageTemplate::factory()->create();
        ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 0,
        ]);

        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => today()->format('Y-m-d'),
            'starts_at' => '10:00',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $data);

        $response->assertCreated();
        $this->assertNull($response->json('package_suggestion'));
    }

    public function test_package_suggestion_returns_purchase_with_most_sessions_remaining()
    {
        $template1 = ServicePackageTemplate::factory()->create(['name' => 'Pacote Menor']);
        $template2 = ServicePackageTemplate::factory()->create(['name' => 'Pacote Maior']);

        ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template1->id,
            'sessions_total' => 4,
            'sessions_remaining' => 1,
        ]);
        $purchaseWithMore = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template2->id,
            'sessions_total' => 8,
            'sessions_remaining' => 5,
        ]);

        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => today()->format('Y-m-d'),
            'starts_at' => '10:00',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $data);

        $response->assertCreated();
        $this->assertNotNull($response->json('package_suggestion'));
        $this->assertEquals($purchaseWithMore->id, $response->json('package_suggestion.purchase_id'));
        $this->assertEquals('Pacote Maior', $response->json('package_suggestion.template_name'));
        $this->assertEquals(5, $response->json('package_suggestion.sessions_remaining'));
    }

    public function test_package_suggestion_only_considers_purchases_from_current_organization()
    {
        $otherOrganization = Organization::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['organization_id' => $otherOrganization->id]);
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 2,
        ]);

        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => today()->format('Y-m-d'),
            'starts_at' => '10:00',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $data);

        $response->assertCreated();
        $this->assertNull($response->json('package_suggestion'));
    }

    public function test_appointment_model_fillable_includes_package_fields()
    {
        $fillable = (new Appointment)->getFillable();

        $this->assertContains('package_purchase_id', $fillable);
        $this->assertContains('package_session_used', $fillable);
    }
}
