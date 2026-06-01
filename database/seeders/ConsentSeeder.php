<?php

namespace Database\Seeders;

use App\Models\Config;
use Illuminate\Database\Seeder;

class ConsentSeeder extends Seeder
{
    public function run(): void
    {
        Config::firstOrCreate(
            ['key' => 'terms_version'],
            ['value' => '1.0.0']
        );

        Config::firstOrCreate(
            ['key' => 'policy_version'],
            ['value' => '1.0.0']
        );
    }
}
