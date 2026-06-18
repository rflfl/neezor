<?php

namespace Tests\Unit\DatabaseFactories;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_ends_at_accounts_for_sub_hour_durations(): void
    {
        $customer = Customer::factory()->create();
        $professional = Professional::factory()->create();
        $service = Service::factory()->create([
            'duration_minutes' => 30,
        ]);

        $appointment = Appointment::factory()->create([
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
        ]);

        $startsAt = $this->extractTime($appointment->getRawOriginal('starts_at'));
        $endsAt = $this->extractTime($appointment->getRawOriginal('ends_at'));

        $this->assertSame(30, $service->duration_minutes);
        $this->assertSame(
            Carbon::createFromFormat('H:i', $startsAt)->addMinutes(30)->format('H:i'),
            $endsAt,
            'ends_at must be starts_at + 30 minutes for a 30-minute service'
        );
    }

    public function test_ends_at_accounts_for_45_minute_durations(): void
    {
        $customer = Customer::factory()->create();
        $professional = Professional::factory()->create();
        $service = Service::factory()->create([
            'duration_minutes' => 45,
        ]);

        $appointment = Appointment::factory()->create([
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
        ]);

        $startsAt = $this->extractTime($appointment->getRawOriginal('starts_at'));
        $endsAt = $this->extractTime($appointment->getRawOriginal('ends_at'));

        $this->assertSame(
            Carbon::createFromFormat('H:i', $startsAt)->addMinutes(45)->format('H:i'),
            $endsAt,
            'ends_at must be starts_at + 45 minutes for a 45-minute service'
        );
    }

    private function extractTime(?string $raw): string
    {
        if ($raw === null) {
            $this->fail('Raw time value is null');
        }

        return substr($raw, 0, 5);
    }
}
