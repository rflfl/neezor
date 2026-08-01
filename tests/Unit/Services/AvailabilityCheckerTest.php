<?php

namespace Tests\Unit\Services;

use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\ProfessionalTimeBlock;
use App\Models\Service;
use App\Models\User;
use App\Services\AvailabilityChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvailabilityCheckerTest extends TestCase
{
    use RefreshDatabase;

    private AvailabilityChecker $checker;

    private Professional $professional;

    protected function setUp(): void
    {
        parent::setUp();

        $this->checker = new AvailabilityChecker;
        $this->professional = Professional::factory()->create();
    }

    /** 2026-06-09 is a Tuesday (day_of_week = 2) */
    private const TUESDAY = '2026-06-09';

    private const TUESDAY_DAY_OF_WEEK = 2;

    public function test_returns_salon_closed_when_day_has_no_business_hour_row(): void
    {
        $reason = $this->checker->unavailabilityReason($this->professional, self::TUESDAY, '10:00', '11:00');

        $this->assertSame('salon_closed', $reason);
        $this->assertFalse($this->checker->isAvailable($this->professional, self::TUESDAY, '10:00', '11:00'));
    }

    public function test_returns_salon_closed_when_day_is_explicitly_closed(): void
    {
        BusinessHour::factory()->closed()->create(['day_of_week' => self::TUESDAY_DAY_OF_WEEK]);

        $reason = $this->checker->unavailabilityReason($this->professional, self::TUESDAY, '10:00', '11:00');

        $this->assertSame('salon_closed', $reason);
    }

    public function test_returns_outside_business_hours_when_interval_starts_before_opening(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '19:00',
        ]);

        $reason = $this->checker->unavailabilityReason($this->professional, self::TUESDAY, '08:00', '09:00');

        $this->assertSame('outside_business_hours', $reason);
    }

    public function test_returns_outside_business_hours_when_interval_ends_after_closing(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '19:00',
        ]);

        $reason = $this->checker->unavailabilityReason($this->professional, self::TUESDAY, '18:30', '19:30');

        $this->assertSame('outside_business_hours', $reason);
    }

    public function test_available_when_inside_business_hours_with_nothing_else_blocking(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '19:00',
        ]);

        $this->assertNull($this->checker->unavailabilityReason($this->professional, self::TUESDAY, '10:00', '11:00'));
        $this->assertTrue($this->checker->isAvailable($this->professional, self::TUESDAY, '10:00', '11:00'));
    }

    public function test_returns_professional_blocked_for_whole_day_block(): void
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

        $reason = $this->checker->unavailabilityReason($this->professional, self::TUESDAY, '10:00', '11:00');

        $this->assertSame('professional_blocked', $reason);
    }

    public function test_returns_professional_blocked_for_overlapping_partial_block(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '19:00',
        ]);

        ProfessionalTimeBlock::factory()->partial('14:00', '16:00')->create([
            'professional_id' => $this->professional->id,
            'date' => self::TUESDAY,
            'created_by' => User::factory(),
        ]);

        $reason = $this->checker->unavailabilityReason($this->professional, self::TUESDAY, '15:00', '16:30');

        $this->assertSame('professional_blocked', $reason);
    }

    public function test_available_when_outside_partial_block_window(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '19:00',
        ]);

        ProfessionalTimeBlock::factory()->partial('14:00', '16:00')->create([
            'professional_id' => $this->professional->id,
            'date' => self::TUESDAY,
            'created_by' => User::factory(),
        ]);

        $this->assertNull($this->checker->unavailabilityReason($this->professional, self::TUESDAY, '16:00', '17:00'));
    }

    public function test_returns_professional_booked_for_overlapping_appointment(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '19:00',
        ]);

        $this->makeAppointment([
            'appointment_date' => self::TUESDAY,
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $reason = $this->checker->unavailabilityReason($this->professional, self::TUESDAY, '10:30', '11:30');

        $this->assertSame('professional_booked', $reason);
    }

    public function test_ignores_cancelled_appointments_when_checking_professional_booked(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '19:00',
        ]);

        $this->makeAppointment([
            'appointment_date' => self::TUESDAY,
            'starts_at' => '10:00',
            'status' => 'cancelled',
        ]);

        $this->assertNull($this->checker->unavailabilityReason($this->professional, self::TUESDAY, '10:00', '11:00'));
    }

    public function test_exclude_appointment_id_ignores_its_own_slot_when_editing(): void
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

        $this->assertNull(
            $this->checker->unavailabilityReason(
                $this->professional,
                self::TUESDAY,
                '10:00',
                '11:00',
                excludeAppointmentId: $appointment->id,
            ),
        );
    }

    private function makeAppointment(array $overrides = []): Appointment
    {
        // ends_at is always derived by AppointmentFactory from starts_at + service duration (it
        // cannot be independently overridden — matches the real controller invariant, see
        // AppointmentFactory::configure()). Fix the service's duration to 60min so callers can
        // reason about starts_at/ends_at pairs directly instead of computing them by hand.
        return Appointment::factory()->create(array_merge([
            'customer_id' => Customer::factory(),
            'professional_id' => $this->professional->id,
            'service_id' => Service::factory()->create(['duration_minutes' => 60])->id,
        ], $overrides));
    }
}
