<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_service_entries', function (Blueprint $table) {
            $table->decimal('original_amount', 10, 2)->nullable()->after('salon_amount');
            $table->integer('loyalty_points_earned')->nullable()->after('original_amount');
            $table->integer('loyalty_points_redeemed')->nullable()->after('loyalty_points_earned');
            $table->decimal('loyalty_discount_amount', 10, 2)->nullable()->after('loyalty_points_redeemed');
        });
    }

    public function down(): void
    {
        Schema::table('daily_service_entries', function (Blueprint $table) {
            $table->dropColumn([
                'original_amount',
                'loyalty_points_earned',
                'loyalty_points_redeemed',
                'loyalty_discount_amount',
            ]);
        });
    }
};
