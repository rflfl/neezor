<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('scheduled_plan_id')->nullable()->after('plan_changed_by_user_id')->constrained('plans')->nullOnDelete();
            $table->timestamp('scheduled_plan_starts_at')->nullable()->after('scheduled_plan_id');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign(['scheduled_plan_id']);
            $table->dropColumn(['scheduled_plan_id', 'scheduled_plan_starts_at']);
        });
    }
};
