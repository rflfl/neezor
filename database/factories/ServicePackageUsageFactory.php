<?php

namespace Database\Factories;

use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageUsage;
use Illuminate\Database\Eloquent\Factories\Factory;

class ServicePackageUsageFactory extends Factory
{
    protected $model = ServicePackageUsage::class;

    public function definition(): array
    {
        return [
            'package_purchase_id' => ServicePackagePurchase::factory(),
            'appointment_id' => null,
            'daily_entry_id' => null,
            'used_at' => now(),
            'created_at' => now(),
        ];
    }
}
