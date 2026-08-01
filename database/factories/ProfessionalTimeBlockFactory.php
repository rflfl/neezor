<?php

namespace Database\Factories;

use App\Models\Professional;
use App\Models\ProfessionalTimeBlock;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProfessionalTimeBlockFactory extends Factory
{
    protected $model = ProfessionalTimeBlock::class;

    public function definition(): array
    {
        return [
            'professional_id' => Professional::factory(),
            'date' => fake()->dateTimeBetween('now', '+30 days')->format('Y-m-d'),
            'starts_at' => null,
            'ends_at' => null,
            'reason' => fake()->optional()->sentence(3),
            'created_by' => User::factory(),
        ];
    }

    public function partial(string $startsAt = '14:00', string $endsAt = '16:00'): self
    {
        return $this->state(fn () => [
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
    }
}
