<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerConsent;
use Illuminate\Database\Eloquent\Factories\Factory;

class CustomerConsentFactory extends Factory
{
    protected $model = CustomerConsent::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'accepted_at' => now(),
        ];
    }
}
