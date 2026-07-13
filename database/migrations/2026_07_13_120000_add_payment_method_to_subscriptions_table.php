<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            // Persist which Asaas payment method is active for this
            // subscription: pix_automatico|cartao|boleto. Nullable so
            // existing Pix Automático subscriptions (v0.5.0) keep working
            // — null is treated as the legacy Pix path.
            $table->string('payment_method', 16)
                ->nullable()
                ->after('provider_subscription_id');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('payment_method');
        });
    }
};
