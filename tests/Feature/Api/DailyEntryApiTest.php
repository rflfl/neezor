<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Support\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Tests\TestCase;

class DailyEntryApiTest extends TestCase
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
        ]);
    }

    // test
    public function test_lists_daily_entries()
    {
        DailyServiceEntry::factory()->count(3)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries');

        $response->assertOk()
            ->assertJsonCount(3, 'data');
    }

    // test
    public function test_creates_a_paid_entry_with_zero_cash_registers_in_the_database()
    {
        $this->assertFalse(Schema::hasTable('cash_registers'));

        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 100.00,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'cash',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $data);

        $response->assertCreated()
            ->assertJsonFragment([
                'gross_amount' => '100.00',
                'professional_amount' => '40.00',
                'salon_amount' => '60.00',
                'payment_status' => 'paid',
            ]);

        $this->assertDatabaseHas('daily_service_entries', [
            'gross_amount' => 100.00,
        ]);
    }

    // test
    public function test_creates_a_pending_entry()
    {
        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 100.00,
            'professional_percentage' => 40,
            'payment_status' => 'pending',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $data);

        $response->assertCreated()
            ->assertJsonFragment([
                'payment_status' => 'pending',
            ]);
    }

    // test
    public function test_calculates_commission_correctly()
    {
        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 150.00,
            'professional_percentage' => 35,
            'payment_status' => 'pending',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $data);

        $response->assertCreated()
            ->assertJsonFragment([
                'professional_amount' => '52.50',
                'salon_amount' => '97.50',
            ]);
    }

    // test
    public function test_updates_payment_status_to_paid()
    {
        $entry = DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'payment_status' => 'pending',
            'salon_amount' => 60,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/daily-service-entries/{$entry->id}", [
                'payment_status' => 'paid',
                'payment_method' => 'pix',
            ]);

        $response->assertOk()
            ->assertJsonFragment([
                'payment_status' => 'paid',
            ]);
    }

    // test
    public function test_updates_gross_amount_and_recalculates_commission()
    {
        $entry = DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'gross_amount' => 100,
            'professional_percentage' => 40,
            'professional_amount' => 40,
            'salon_amount' => 60,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/daily-service-entries/{$entry->id}", [
                'gross_amount' => 200.00,
            ]);

        $response->assertOk()
            ->assertJsonFragment([
                'gross_amount' => '200.00',
                'professional_amount' => '80.00',
                'salon_amount' => '120.00',
            ]);
    }

    // test
    public function test_deletes_entry()
    {
        $entry = DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'payment_status' => 'paid',
            'salon_amount' => 60,
        ]);

        $this->actingAs($this->user)
            ->deleteJson("/api/daily-service-entries/{$entry->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('daily_service_entries', ['id' => $entry->id]);
    }

    // test
    public function test_filters_entries_by_date()
    {
        $today = today()->format('Y-m-d');

        DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => $today,
            'payment_status' => 'paid',
        ]);

        DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->subDay()->format('Y-m-d'),
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?today=1');

        $response->assertOk();
        $this->assertGreaterThanOrEqual(1, count($response->json('data')));
    }

    // test
    public function test_lancamentos_page_lists_entries_for_selected_date()
    {
        $today = today()->format('Y-m-d');

        DailyServiceEntry::factory()->count(3)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => $today,
            'gross_amount' => 100,
            'professional_percentage' => 40,
            'payment_status' => 'pending',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/daily-service-entries?date={$today}");

        $response->assertOk()->assertJsonCount(3, 'data');
    }

    // test
    public function test_rejects_invalid_date_format_with_422()
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?date=foo');

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['date']])
            ->assertJsonFragment(['message' => 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.']);
    }

    // test
    public function test_rejects_semantically_invalid_dates_with_422()
    {
        $badDates = ['2026-13-45', '2026-01-32', '2026-00-01', '0000-01-01'];

        foreach ($badDates as $bad) {
            $this->actingAs($this->user)
                ->getJson("/api/daily-service-entries?date={$bad}")
                ->assertUnprocessable()
                ->assertJsonStructure(['message', 'errors' => ['date']])
                ->assertJsonFragment(['message' => 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.']);
        }
    }

    // test
    public function test_filters_entries_by_payment_status()
    {
        DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'payment_status' => 'paid',
        ]);

        DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'payment_status' => 'pending',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?payment_status=paid');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    public function test_store_validation_accepts_credit(): void
    {
        $rules = [
            'payment_method' => ['sometimes', 'string', Rule::in(PaymentMethod::ALL)],
        ];

        $validator = Validator::make(
            ['payment_method' => 'credit'],
            $rules,
        );

        $this->assertFalse($validator->fails());
    }

    public function test_store_validation_accepts_debit(): void
    {
        $rules = [
            'payment_method' => ['sometimes', 'string', Rule::in(PaymentMethod::ALL)],
        ];

        $validator = Validator::make(
            ['payment_method' => 'debit'],
            $rules,
        );

        $this->assertFalse($validator->fails());
    }

    public function test_store_validation_rejects_card(): void
    {
        $rules = [
            'payment_method' => ['sometimes', 'string', Rule::in(PaymentMethod::ALL)],
        ];

        $validator = Validator::make(
            ['payment_method' => 'card'],
            $rules,
        );

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('payment_method', $validator->errors()->toArray());
    }

    public function test_store_post_rejects_card_with_422(): void
    {
        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 100.00,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'card',
        ];

        $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment_method']);
    }

    public function test_index_filters_by_payment_method(): void
    {
        DailyServiceEntry::factory()->count(3)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'payment_status' => 'paid',
            'payment_method' => 'credit',
        ]);

        DailyServiceEntry::factory()->count(2)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'payment_status' => 'paid',
            'payment_method' => 'cash',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?payment_method=credit');

        $response->assertOk();
        $this->assertCount(3, $response->json('data'));
    }

    public function test_index_filters_by_customer_id(): void
    {
        $otherCustomer = Customer::factory()->create();

        DailyServiceEntry::factory()->count(2)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);
        DailyServiceEntry::factory()->create([
            'customer_id' => $otherCustomer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/daily-service-entries?customer_id={$this->customer->id}");

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(2, $data);

        foreach ($data as $row) {
            $this->assertEquals($this->customer->id, $row['customer_id']);
        }
    }

    public function test_index_filters_by_date_range(): void
    {
        DailyServiceEntry::factory()->count(3)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'payment_status' => 'paid',
            'service_date' => '2026-06-01',
        ]);

        DailyServiceEntry::factory()->count(2)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'payment_status' => 'paid',
            'service_date' => '2026-06-08',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?start_date=2026-06-01&end_date=2026-06-07');

        $response->assertOk();
        $this->assertCount(3, $response->json('data'));
    }

    public function test_index_rejects_invalid_payment_method_silently(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?payment_method=bitcoin');

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    public function test_index_rejects_invalid_start_date_with_422(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?start_date=garbage&end_date=2026-06-07');

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['start_date']])
            ->assertJsonFragment(['start_date' => ['Parâmetro "start_date" inválido. Use o formato YYYY-MM-DD.']]);
    }

    public function test_index_rejects_semantically_invalid_start_date_with_422(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?start_date=2026-13-01&end_date=2026-06-07');

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['start_date']])
            ->assertJsonFragment(['start_date' => ['Parâmetro "start_date" inválido. Use o formato YYYY-MM-DD.']]);
    }

    public function test_index_rejects_invalid_end_date_with_422(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?start_date=2026-06-01&end_date=not-a-date');

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['end_date']])
            ->assertJsonFragment(['end_date' => ['Parâmetro "end_date" inválido. Use o formato YYYY-MM-DD.']]);
    }

    public function test_index_rejects_end_date_before_start_date(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?start_date=2026-06-10&end_date=2026-06-01');

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['end_date']])
            ->assertJsonFragment(['end_date' => ['A data final deve ser maior ou igual à data inicial.']]);
    }

    public function test_index_rejects_single_digit_month_in_range(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?start_date=2026-6-01&end_date=2026-06-07');

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['start_date']]);
    }

    public function test_index_rejects_array_valued_date_range_params(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?start_date[]=2026-01-01&end_date[]=2026-01-31');

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['start_date']);
    }

    public function test_index_rejects_start_date_without_end_date_with_422(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?start_date=2026-06-01');

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors'])
            ->assertJsonFragment(['message' => 'Informe start_date e end_date juntos, ou nenhum dos dois.']);
    }

    public function test_index_rejects_end_date_without_start_date_with_422(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/daily-service-entries?end_date=2026-06-07');

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors'])
            ->assertJsonFragment(['message' => 'Informe start_date e end_date juntos, ou nenhum dos dois.']);
    }

    public function test_index_falls_back_to_date_when_no_range(): void
    {
        $date = '2026-06-01';

        DailyServiceEntry::factory()->count(2)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => $date,
        ]);

        DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => '2026-06-08',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/daily-service-entries?date={$date}");

        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
    }

    private function enableLoyalty(float $ratio = 1.0): void
    {
        $this->organization->update([
            'loyalty_enabled' => true,
            'loyalty_points_per_currency_unit' => $ratio,
        ]);
        \App\Services\TenantManager::setCurrentTenant($this->organization->fresh());
    }

    public function test_creating_a_paid_entry_credits_loyalty_points(): void
    {
        $this->enableLoyalty(1.0);

        $response = $this->actingAs($this->user)->postJson('/api/daily-service-entries', [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 120.00,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'cash',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('loyalty_point_transactions', [
            'customer_id' => $this->customer->id,
            'type' => 'earn',
            'points' => 120,
        ]);
    }

    public function test_updating_payment_status_from_paid_to_pending_reverses_points(): void
    {
        $this->enableLoyalty(1.0);
        $entry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'gross_amount' => 100,
        ]);
        app(\App\Services\LoyaltyPointService::class)->earn($entry);

        $response = $this->actingAs($this->user)
            ->putJson("/api/daily-service-entries/{$entry->id}", [
                'payment_status' => 'pending',
            ]);

        $response->assertOk();
        $this->assertEquals(0, app(\App\Services\LoyaltyPointService::class)->balanceFor($this->customer));
    }

    public function test_updating_payment_status_from_pending_to_paid_credits_points(): void
    {
        $this->enableLoyalty(1.0);
        $entry = DailyServiceEntry::factory()->pending()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'gross_amount' => 80,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/daily-service-entries/{$entry->id}", [
                'payment_status' => 'paid',
                'payment_method' => 'pix',
            ]);

        $response->assertOk();
        $this->assertEquals(80, app(\App\Services\LoyaltyPointService::class)->balanceFor($this->customer));
    }

    public function test_updating_gross_amount_on_paid_entry_adjusts_points_by_delta(): void
    {
        $this->enableLoyalty(1.0);
        $entry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'gross_amount' => 100,
            'professional_percentage' => 40,
        ]);
        app(\App\Services\LoyaltyPointService::class)->earn($entry);

        $response = $this->actingAs($this->user)
            ->putJson("/api/daily-service-entries/{$entry->id}", [
                'gross_amount' => 150,
            ]);

        $response->assertOk();
        $this->assertEquals(150, app(\App\Services\LoyaltyPointService::class)->balanceFor($this->customer));
    }

    public function test_deleting_an_entry_reverses_its_earned_points(): void
    {
        $this->enableLoyalty(1.0);
        $entry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'gross_amount' => 90,
        ]);
        app(\App\Services\LoyaltyPointService::class)->earn($entry);

        $response = $this->actingAs($this->user)
            ->deleteJson("/api/daily-service-entries/{$entry->id}");

        $response->assertNoContent();
        $this->assertEquals(0, app(\App\Services\LoyaltyPointService::class)->balanceFor($this->customer));
    }

    public function test_redeeming_points_discounts_entry_and_keeps_commission_on_original_amount(): void
    {
        $this->enableLoyalty(1.0);
        $earningEntry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'gross_amount' => 1000,
        ]);
        app(\App\Services\LoyaltyPointService::class)->earn($earningEntry);

        $response = $this->actingAs($this->user)->postJson('/api/daily-service-entries', [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 150.00,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'cash',
            'loyalty_points_redeemed' => 50,
        ]);

        $response->assertCreated()
            ->assertJsonFragment([
                'gross_amount' => '100.00',
                'professional_amount' => '60.00',
            ]);

        $this->assertDatabaseHas('daily_service_entries', [
            'id' => $response->json('id'),
            'original_amount' => 150.00,
            'loyalty_points_redeemed' => 50,
        ]);
    }

    public function test_redeeming_more_points_than_balance_returns_422(): void
    {
        $this->enableLoyalty(1.0);

        $response = $this->actingAs($this->user)->postJson('/api/daily-service-entries', [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 150.00,
            'professional_percentage' => 40,
            'payment_status' => 'paid',
            'payment_method' => 'cash',
            'loyalty_points_redeemed' => 50,
        ]);

        $response->assertUnprocessable();
    }
}
