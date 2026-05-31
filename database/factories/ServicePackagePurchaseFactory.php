<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

class ServicePackagePurchaseFactory extends Factory
{
    protected $model = ServicePackagePurchase::class;

    public function definition(): array
    {
        $sessionsQuantity = fake()->numberBetween(1, 10);

        return [
            'customer_id' => Customer::factory(),
            'package_template_id' => ServicePackageTemplate::factory(),
            'sessions_total' => $sessionsQuantity,
            'sessions_remaining' => $sessionsQuantity,
            'purchase_date' => fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d'),
        ];
    }
}
