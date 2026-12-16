<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('plans')->orderBy('id')->chunkById(100, function ($plans): void {
            foreach ($plans as $plan) {
                $features = json_decode($plan->features ?? '{}', true, 512, JSON_THROW_ON_ERROR) ?? [];
                $features['max_customers'] = null;
                DB::table('plans')->where('id', $plan->id)->update([
                    'features' => json_encode($features, JSON_THROW_ON_ERROR),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Commercial limits cannot be reconstructed from an unlimited policy.
    }
};
