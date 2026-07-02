<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('last_charge_at')->nullable()->after('current_period_end');
            $table->string('last_payment_status', 20)->nullable()->after('last_charge_at');
            $table->timestamp('last_payment_failure_at')->nullable()->after('last_payment_status');
            $table->string('asaas_pix_authorization_id')->nullable()->after('provider_subscription_id');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->string('provider_customer_id')->nullable()->after('plan');
            $table->index('provider_customer_id');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn([
                'last_charge_at',
                'last_payment_status',
                'last_payment_failure_at',
                'asaas_pix_authorization_id',
            ]);
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropIndex(['provider_customer_id']);
            $table->dropColumn('provider_customer_id');
        });
    }
};
