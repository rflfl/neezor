<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AppointmentAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private const TUESDAY = '2026-06-09';

    private const TUESDAY_DAY_OF_WEEK = 2;

    private User $user;

    private Customer $customer;

    private Professional $professional;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->customer = Customer::factory()->create();
        $this->professional = Professional::factory()->create();
        $this->service = Service::factory()->create(['duration_minutes' => 60]);

        BusinessHour::factory()->closed()->create(['day_of_week' => self::TUESDAY_DAY_OF_WEEK]);
    }

    public function test_store_returns_outside_availability_true_but_still_creates(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/appointments', [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => self::TUESDAY,
            'starts_at' => '10:00',
        ]);

        $response->assertCreated();
        $this->assertTrue($response->json('outside_availability'));
    }

    public function test_update_includes_outside_availability(): void
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => self::TUESDAY,
            'starts_at' => '10:00',
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/appointments/{$appointment->id}", ['notes' => 'updated']);

        $response->assertOk();
        $this->assertTrue($response->json('outside_availability'));
    }

    public function test_index_query_count_does_not_scale_with_appointment_count(): void
    {
        // The real property under test: availability batching must not be O(n) with the number
        // of appointments. An absolute query-count threshold would be arbitrary (it also includes
        // pagination, eager-loading of customer/professional/service, etc.) — comparing 3 vs 9
        // appointments and asserting the count doesn't grow is the actual guarantee that matters.
        $countQueriesFor = function (int $appointmentCount): int {
            Appointment::query()->forceDelete();

            for ($i = 0; $i < $appointmentCount; $i++) {
                Appointment::factory()->create([
                    'customer_id' => $this->customer->id,
                    'professional_id' => $this->professional->id,
                    'service_id' => $this->service->id,
                    'appointment_date' => self::TUESDAY,
                    'starts_at' => sprintf('%02d:00', 9 + $i),
                ]);
            }

            DB::enableQueryLog();
            DB::flushQueryLog();

            $this->actingAs($this->user)->getJson('/api/appointments?date='.self::TUESDAY)->assertOk();

            return count(DB::getQueryLog());
        };

        $queriesForThree = $countQueriesFor(3);
        $queriesForNine = $countQueriesFor(9);

        // Small variance (+/-3) is tolerated for incidental query-plan differences unrelated to
        // availability batching (e.g. eager-load chunking); a per-row scale (N+1) would blow well
        // past that for a 3x increase in appointment count.
        $this->assertLessThanOrEqual(
            $queriesForThree + 3,
            $queriesForNine,
            "Expected roughly the same query count for 3 vs 9 appointments (got {$queriesForThree} vs {$queriesForNine}) — availability batching must not scale with row count.",
        );
    }
}
