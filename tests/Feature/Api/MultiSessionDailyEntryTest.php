<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MultiSessionDailyEntryTest extends TestCase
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

    private function basePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 100.00,
            'professional_percentage' => 40,
            'payment_status' => 'pending',
        ], $overrides);
    }

    private function makeSeries(int $count = 3, string $status = 'completed'): array
    {
        $seriesId = (string) Str::orderedUuid();
        $appointments = [];

        for ($i = 0; $i < $count; $i++) {
            $appointments[] = Appointment::factory()->create([
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'series_id' => $seriesId,
                'appointment_date' => now()->addDays($i * 7)->format('Y-m-d'),
                'starts_at' => '10:00',
                'status' => $status,
                'service_price' => 100,
                'professional_percentage' => 40,
            ]);
        }

        return $appointments;
    }

    #[Test]
    public function test_first_session_creates_entry_with_total_value_n_times_price(): void
    {
        $sessions = $this->makeSeries(3);
        $first = $sessions[0];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $first->id,
                'gross_amount' => 50.00,
            ]));

        $response->assertCreated()
            ->assertJsonFragment([
                'appointment_id' => $first->id,
                'gross_amount' => '300.00',
                'original_appointment_price' => '100.00',
            ]);
    }

    #[Test]
    public function test_first_session_entry_gross_amount_overrides_input(): void
    {
        $sessions = $this->makeSeries(4);
        $first = $sessions[0];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $first->id,
                'gross_amount' => 99.99,
            ]));

        $response->assertCreated()
            ->assertJsonFragment([
                'gross_amount' => '400.00',
            ]);
    }

    #[Test]
    public function test_first_session_entry_has_original_appointment_price_equal_to_service_price(): void
    {
        $sessions = $this->makeSeries(2);
        $first = $sessions[0];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $first->id,
            ]));

        $response->assertCreated()
            ->assertJsonFragment([
                'original_appointment_price' => '100.00',
            ]);
    }

    #[Test]
    public function test_second_session_cannot_create_entry_returns_422(): void
    {
        $sessions = $this->makeSeries(3);
        $second = $sessions[1];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $second->id,
            ]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['appointment_id']);

        $this->assertDatabaseCount('daily_service_entries', 0);
    }

    #[Test]
    public function test_third_session_cannot_create_entry_returns_422(): void
    {
        $sessions = $this->makeSeries(3);
        $third = $sessions[2];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $third->id,
            ]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['appointment_id']);

        $this->assertDatabaseCount('daily_service_entries', 0);
    }

    #[Test]
    public function test_single_appointment_creates_entry_with_normal_value(): void
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'status' => 'completed',
            'service_price' => 100,
            'professional_percentage' => 40,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
                'gross_amount' => 100.00,
            ]));

        $response->assertCreated()
            ->assertJsonFragment([
                'appointment_id' => $appointment->id,
                'gross_amount' => '100.00',
                'original_appointment_price' => '100.00',
            ]);
    }

    #[Test]
    public function test_first_session_entry_with_payment_status_paid_creates_entry_with_zero_cash_registers(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('cash_registers'));

        $sessions = $this->makeSeries(3);
        $first = $sessions[0];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $first->id,
                'payment_status' => 'paid',
                'payment_method' => 'pix',
            ]));

        $response->assertCreated()
            ->assertJsonFragment(['payment_status' => 'paid']);
    }

    #[Test]
    public function test_first_session_entry_with_payment_status_pending_succeeds(): void
    {
        $sessions = $this->makeSeries(3);
        $first = $sessions[0];

        $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $first->id,
                'payment_status' => 'pending',
            ]))
            ->assertCreated()
            ->assertJsonFragment(['payment_status' => 'pending']);
    }

    #[Test]
    public function test_first_session_entry_with_cancelled_appointment_returns_422(): void
    {
        $sessions = $this->makeSeries(3, 'cancelled');
        $first = $sessions[0];

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $first->id,
            ]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['appointment_id']);

        $this->assertDatabaseCount('daily_service_entries', 0);
    }

    #[Test]
    public function test_double_entry_for_same_appointment_returns_422(): void
    {
        $sessions = $this->makeSeries(3);
        $first = $sessions[0];

        $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $first->id,
            ]))
            ->assertCreated();

        $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $first->id,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['appointment_id']);
    }

    #[Test]
    public function test_entry_for_appointment_without_series_id_works_normally(): void
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'status' => 'completed',
            'service_price' => 100,
            'professional_percentage' => 40,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
                'gross_amount' => 100.00,
            ]));

        $response->assertCreated()
            ->assertJsonFragment([
                'gross_amount' => '100.00',
            ]);
    }

    #[Test]
    public function test_session_number_one_implies_first_session_even_if_dates_differ(): void
    {
        $seriesId = (string) Str::orderedUuid();

        $first = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-08-01',
            'starts_at' => '10:00',
            'status' => 'completed',
            'service_price' => 100,
            'professional_percentage' => 40,
        ]);

        $second = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-08-15',
            'starts_at' => '10:00',
            'status' => 'completed',
            'service_price' => 100,
            'professional_percentage' => 40,
        ]);

        $this->assertTrue($first->refresh()->is_first_session);
        $this->assertFalse($second->refresh()->is_first_session);

        $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $second->id,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['appointment_id']);
    }
}
