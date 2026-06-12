<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_service_entries', function (Blueprint $table) {
            $table->decimal('original_appointment_price', 10, 2)
                ->nullable()
                ->after('gross_amount');
        });
    }

    public function down(): void
    {
        Schema::table('daily_service_entries', function (Blueprint $table) {
            $table->dropColumn('original_appointment_price');
        });
    }
};
