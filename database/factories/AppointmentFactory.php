<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

class AppointmentFactory extends Factory
{
    protected $model = Appointment::class;

    public function configure(): static
    {
        // definition() computes ends_at from its own randomly-picked starts_at — if a caller
        // overrides starts_at without also overriding ends_at, the two go out of sync (harmless
        // while conflict detection only compared starts_at equality, but real interval-overlap
        // detection needs ends_at to actually reflect the final starts_at + service duration).
        return $this->afterMaking(function (Appointment $appointment) {
            $service = Service::find($appointment->service_id) ?? Service::factory()->create();

            $startsAt = $appointment->starts_at instanceof \DateTimeInterface
                ? Carbon::instance($appointment->starts_at)
                : Carbon::createFromFormat('H:i', (string) $appointment->starts_at);

            $appointment->ends_at = $startsAt->copy()
                ->addMinutes((int) $service->duration_minutes)
                ->format('H:i');
        });
    }

    public function definition(): array
    {
        $service = Service::inRandomOrder()->first() ?? Service::factory()->create();
        $professionalPercentage = $service->professional_percentage;
        $servicePrice = $service->price;
        $professionalAmount = round($servicePrice * $professionalPercentage / 100, 2);
        $salonAmount = $servicePrice - $professionalAmount;

        $hour = fake()->numberBetween(8, 18);
        $minute = fake()->randomElement(['00', '30']);
        $startsAt = sprintf('%02d:%s', $hour, $minute);
        $endsAt = Carbon::createFromFormat('H:i', $startsAt)
            ->addMinutes((int) $service->duration_minutes)
            ->format('H:i');

        return [
            'customer_id' => Customer::factory(),
            'professional_id' => Professional::factory(),
            'service_id' => $service->id,
            'appointment_date' => fake()->dateTimeBetween('-30 days', '+30 days')->format('Y-m-d'),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => fake()->randomElement(['scheduled', 'confirmed', 'completed', 'cancelled', 'no_show']),
            'service_price' => $servicePrice,
            'professional_percentage' => $professionalPercentage,
            'professional_amount' => $professionalAmount,
            'salon_amount' => $salonAmount,
            'notes' => fake()->optional(0.2)->sentence(),
        ];
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'status' => 'completed',
        ]);
    }
}
