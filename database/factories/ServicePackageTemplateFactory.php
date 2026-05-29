<?php

namespace Database\Factories;

use App\Models\ServicePackageTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

class ServicePackageTemplateFactory extends Factory
{
    protected $model = ServicePackageTemplate::class;

    public function definition(): array
    {
        return [
            'name' => fake()->randomElement([
                'Pacote Manicure', 'Pacote Cabelo', 'Pacote Cabelo + Escova',
                'Pacote Beauty Completo', 'Pacote Noivas', 'Pacote Mensal',
            ]),
            'sessions_quantity' => fake()->numberBetween(1, 10),
            'price' => fake()->randomFloat(2, 50, 500),
            'is_active' => true,
        ];
    }
}
