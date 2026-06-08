<?php

namespace Tests\Feature\Api;

use App\Models\CashRegister;
use App\Models\DailyServiceEntry;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\User;
use App\Services\CashRegisterStatus;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyServiceEntryPackageSuggestionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Customer $customer;
    protected Professional $professional;
    protected Service $service;
    protected CashRegister $cashRegister;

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
        ]);
        $this->cashRegister = CashRegister::factory()->openToday()->create();
    }

    public function test_daily_entry_returns_package_suggestion_when_customer_has_active_package()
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
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 100,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'pix',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $data);

        $response->assertCreated();
        $this->assertNotNull($response->json('package_suggestion'));
        $this->assertEquals($purchase->id, $response->json('package_suggestion.purchase_id'));
        $this->assertEquals('Pacote Manicure', $response->json('package_suggestion.template_name'));
        $this->assertEquals(2, $response->json('package_suggestion.sessions_remaining'));
    }

    public function test_daily_entry_returns_null_package_suggestion_when_customer_has_no_package()
    {
        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 100,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'pix',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $data);

        $response->assertCreated();
        $this->assertNull($response->json('package_suggestion'));
    }

    public function test_daily_entry_returns_null_package_suggestion_when_all_sessions_used()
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
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 100,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'pix',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $data);

        $response->assertCreated();
        $this->assertNull($response->json('package_suggestion'));
    }

    public function test_package_suggestion_only_considers_purchases_from_current_organization()
    {
        $otherOrganization = \App\Models\Organization::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['organization_id' => $otherOrganization->id]);
        ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 2,
        ]);

        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 100,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'pix',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $data);

        $response->assertCreated();
        $this->assertNull($response->json('package_suggestion'));
    }

    public function test_daily_service_entry_model_fillable_includes_package_fields()
    {
        $fillable = (new DailyServiceEntry())->getFillable();

        $this->assertContains('package_purchase_id', $fillable);
        $this->assertContains('package_session_used', $fillable);
    }

    public function test_paid_entry_blocked_when_state_closed_returns_cash_register_state_closed()
    {
        // No open register at all
        $this->cashRegister->delete();

        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 100,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'pix',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $data);

        $response->assertStatus(422)
            ->assertJsonPath('cash_register_state.state', 'closed');
    }

    public function test_paid_entry_blocked_when_state_stale_returns_cash_register_state_stale_with_register()
    {
        // Close the setUp register, create a stale one (yesterday)
        $this->cashRegister->delete();
        $staleRegister = CashRegister::factory()->openYesterday()->create();

        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 100,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'pix',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $data);

        $response->assertStatus(422)
            ->assertJsonPath('cash_register_state.state', 'stale')
            ->assertJsonPath('cash_register_state.register.id', $staleRegister->id);
    }

    public function test_paid_entry_succeeds_when_state_open_does_not_include_cash_register_state()
    {
        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 100,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'pix',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $data);

        $response->assertCreated();
        $this->assertArrayNotHasKey('cash_register_state', $response->json());
    }
}