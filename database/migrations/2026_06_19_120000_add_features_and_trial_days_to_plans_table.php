<?php

use App\Support\Billing\PlanDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->json('features')->nullable()->after('description');
            $table->unsignedSmallInteger('trial_days')
                ->default(PlanDefaults::BASIC['trial_days'])
                ->after('features');
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['features', 'trial_days']);
        });
    }
};
