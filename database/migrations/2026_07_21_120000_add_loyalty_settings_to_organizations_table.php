<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->boolean('loyalty_enabled')->default(false)->after('billing_document');
            $table->decimal('loyalty_points_per_currency_unit', 6, 2)->default(1.00)->after('loyalty_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['loyalty_enabled', 'loyalty_points_per_currency_unit']);
        });
    }
};
