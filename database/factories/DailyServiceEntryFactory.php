<?php

namespace Database\Factories;

use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Support\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\Factory;

class DailyServiceEntryFactory extends Factory
{
    protected $model = DailyServiceEntry::class;

    public function definition(): array
    {
        $grossAmount = fake()->randomFloat(2, 30, 300);
        $professionalPercentage = fake()->randomElement([30, 35, 40, 45, 50]);
        $professionalAmount = round($grossAmount * $professionalPercentage / 100, 2);
        $salonAmount = $grossAmount - $professionalAmount;
        $paymentStatus = fake()->randomElement(['pending', 'paid']);

        return [
            'customer_id' => Customer::factory(),
            'professional_id' => Professional::factory(),
            'service_id' => Service::factory(),
            'cash_register_id' => $paymentStatus === 'paid' ? CashRegister::factory() : null,
            'appointment_id' => null,
            'service_date' => fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d'),
            'gross_amount' => $grossAmount,
            'original_appointment_price' => fake()->randomFloat(2, 30, 300),
            'professional_percentage' => $professionalPercentage,
            'professional_amount' => $professionalAmount,
            'salon_amount' => $salonAmount,
            'payment_status' => $paymentStatus,
            'payment_method' => $paymentStatus === 'paid' ? fake()->randomElement(PaymentMethod::ALL) : null,
            'notes' => fake()->optional(0.2)->sentence(),
        ];
    }

    public function paid(): static
    {
        return $this->state(fn () => [
            'payment_status' => 'paid',
            'payment_method' => 'pix',
            'cash_register_id' => CashRegister::factory(),
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'payment_status' => 'pending',
            'payment_method' => null,
            'cash_register_id' => null,
        ]);
    }

    public function forCashRegister(CashRegister $cashRegister): static
    {
        return $this->state(fn () => [
            'cash_register_id' => $cashRegister->id,
            'payment_status' => 'paid',
        ]);
    }
}
