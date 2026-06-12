<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('daily_service_entry_id')
                ->nullable()
                ->constrained('daily_service_entries')
                ->nullOnDelete();

            $table->unique('daily_service_entry_id', 'appointments_daily_service_entry_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropUnique('appointments_daily_service_entry_id_unique');
            $table->dropForeign(['daily_service_entry_id']);
            $table->dropColumn('daily_service_entry_id');
        });
    }
};
