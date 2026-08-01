<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\ProfessionalTimeBlock;
use App\Models\Service;
use App\Models\User;
use App\Services\AvailabilityChecker;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AppointmentAvailabilityMacroTest extends TestCase
{
    use RefreshDatabase;

    private const TUESDAY = '2026-06-09';

    private const TUESDAY_DAY_OF_WEEK = 2;

    private Professional $professional;

    private Customer $customer;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->professional = Professional::factory()->create();
        $this->customer = Customer::factory()->create();
        $this->service = Service::factory()->create(['duration_minutes' => 60]);
    }

    private function makeAppointment(array $overrides = []): Appointment
    {
        return Appointment::factory()->create(array_merge([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ], $overrides));
    }

    public function test_load_availability_on_empty_collection_issues_no_queries(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();

        $result = (new Collection)->loadAvailability();

        $this->assertCount(0, DB::getQueryLog());
        $this->assertCount(0, $result);
    }

    public function test_load_availability_is_false_when_nothing_blocks_the_appointment(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '19:00',
        ]);

        $appointment = $this->makeAppointment([
            'appointment_date' => self::TUESDAY,
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        // Sanity check: the appointment itself must not count as its own conflict via
        // AvailabilityChecker (mirrors excludeAppointmentId semantics the macro must replicate).
        $checker = new AvailabilityChecker;
        $this->assertTrue($checker->isAvailable(
            $this->professional,
            self::TUESDAY,
            '10:00',
            $appointment->ends_at->format('H:i'),
            excludeAppointmentId: $appointment->id,
        ));

        $result = Appointment::all();
        $result->loadAvailability();

        $this->assertFalse($result->firstWhere('id', $appointment->id)->getAttributes()['outside_availability']);
    }

    public function test_load_availability_flags_appointment_outside_business_hours(): void
    {
        BusinessHour::factory()->closed()->create(['day_of_week' => self::TUESDAY_DAY_OF_WEEK]);

        $appointment = $this->makeAppointment([
            'appointment_date' => self::TUESDAY,
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $result = Appointment::all();
        $result->loadAvailability();

        $this->assertTrue($result->firstWhere('id', $appointment->id)->getAttributes()['outside_availability']);
    }

    public function test_load_availability_flags_appointment_blocked_by_time_block(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '19:00',
        ]);

        ProfessionalTimeBlock::factory()->create([
            'professional_id' => $this->professional->id,
            'date' => self::TUESDAY,
            'created_by' => User::factory(),
        ]);

        $appointment = $this->makeAppointment([
            'appointment_date' => self::TUESDAY,
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $result = Appointment::all();
        $result->loadAvailability();

        $this->assertTrue($result->firstWhere('id', $appointment->id)->getAttributes()['outside_availability']);
    }

    public function test_load_availability_applies_to_non_series_appointments_too(): void
    {
        // Unlike has_conflict, outside_availability is NOT restricted to series appointments.
        BusinessHour::factory()->closed()->create(['day_of_week' => self::TUESDAY_DAY_OF_WEEK]);

        $appointment = $this->makeAppointment([
            'appointment_date' => self::TUESDAY,
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $this->assertNull($appointment->series_id);

        $result = Appointment::all();
        $result->loadAvailability();

        $this->assertTrue($result->firstWhere('id', $appointment->id)->getAttributes()['outside_availability']);
    }

    public function test_load_availability_uses_a_fixed_small_number_of_queries(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '19:00',
        ]);

        for ($i = 0; $i < 10; $i++) {
            $this->makeAppointment([
                'appointment_date' => self::TUESDAY,
                'starts_at' => sprintf('%02d:00', 9 + $i),
                'status' => 'scheduled',
            ]);
        }

        $result = Appointment::all();

        DB::enableQueryLog();
        DB::flushQueryLog();

        $result->loadAvailability();

        $queryCount = count(DB::getQueryLog());
        $this->assertLessThanOrEqual(
            4,
            $queryCount,
            "Expected at most 4 fixed queries for loadAvailability regardless of collection size, got {$queryCount}",
        );
    }

    public function test_index_endpoint_includes_outside_availability(): void
    {
        BusinessHour::factory()->closed()->create(['day_of_week' => self::TUESDAY_DAY_OF_WEEK]);

        $user = User::factory()->create();

        $this->makeAppointment([
            'appointment_date' => self::TUESDAY,
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($user)->getJson('/api/appointments?date='.self::TUESDAY);

        $response->assertOk();
        $data = $response->json('data');
        $this->assertTrue($data[0]['outside_availability']);
    }
}
