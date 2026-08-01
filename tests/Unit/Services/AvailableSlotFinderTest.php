<?php

namespace Tests\Unit\Services;

use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\ProfessionalTimeBlock;
use App\Models\Service;
use App\Models\User;
use App\Services\AvailableSlotFinder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvailableSlotFinderTest extends TestCase
{
    use RefreshDatabase;

    /** 2026-06-09 is a Tuesday (day_of_week = 2) */
    private const TUESDAY = '2026-06-09';

    private const TUESDAY_DAY_OF_WEEK = 2;

    private AvailableSlotFinder $finder;

    private Professional $professional;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->finder = new AvailableSlotFinder;
        $this->professional = Professional::factory()->create();
        $this->service = Service::factory()->create(['duration_minutes' => 60]);
    }

    public function test_generates_candidates_stepped_by_service_duration_within_business_hours(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '11:00',
        ]);

        $slots = $this->finder->forDate($this->professional, $this->service, self::TUESDAY);

        $this->assertSame(['09:00', '10:00'], $slots);
    }

    public function test_returns_empty_array_when_day_is_closed(): void
    {
        BusinessHour::factory()->closed()->create(['day_of_week' => self::TUESDAY_DAY_OF_WEEK]);

        $slots = $this->finder->forDate($this->professional, $this->service, self::TUESDAY);

        $this->assertSame([], $slots);
    }

    public function test_returns_empty_array_when_no_business_hour_row_exists(): void
    {
        $slots = $this->finder->forDate($this->professional, $this->service, self::TUESDAY);

        $this->assertSame([], $slots);
    }

    public function test_excludes_candidate_overlapping_an_existing_appointment(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '11:00',
        ]);

        Appointment::factory()->create([
            'customer_id' => Customer::factory(),
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => self::TUESDAY,
            'starts_at' => '09:00',
            'status' => 'scheduled',
        ]);

        $slots = $this->finder->forDate($this->professional, $this->service, self::TUESDAY);

        $this->assertSame(['10:00'], $slots);
    }

    public function test_excludes_candidate_covered_by_a_whole_day_time_block(): void
    {
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '11:00',
        ]);

        ProfessionalTimeBlock::factory()->create([
            'professional_id' => $this->professional->id,
            'date' => self::TUESDAY,
            'created_by' => User::factory(),
        ]);

        $slots = $this->finder->forDate($this->professional, $this->service, self::TUESDAY);

        $this->assertSame([], $slots);
    }

    public function test_last_candidate_never_ends_after_closing_time(): void
    {
        // 09:00-19:00 with a 90min service -> candidates 09:00,10:30,12:00,13:30,15:00,16:30 -
        // 18:00 would end at 19:30, past closing, so it must NOT be a candidate.
        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '19:00',
        ]);
        $longService = Service::factory()->create(['duration_minutes' => 90]);

        $slots = $this->finder->forDate($this->professional, $longService, self::TUESDAY);

        $this->assertSame(['09:00', '10:30', '12:00', '13:30', '15:00', '16:30'], $slots);
    }
}
