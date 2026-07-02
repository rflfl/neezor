<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->boolean('cancel_at_period_end')->default(false)->after('provider_subscription_id');
            $table->timestamp('cancel_scheduled_at')->nullable()->after('cancel_at_period_end');
            $table->foreignId('plan_changed_by_user_id')
                ->nullable()
                ->after('cancel_scheduled_at')
                ->constrained('users')
                ->nullOnDelete();

            $table->index(
                ['organization_id', 'cancel_at_period_end', 'current_period_end'],
                'subscriptions_cancellation_due_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex('subscriptions_cancellation_due_idx');
            $table->dropConstrainedForeignId('plan_changed_by_user_id');
            $table->dropColumn(['cancel_at_period_end', 'cancel_scheduled_at']);
        });
    }
};
