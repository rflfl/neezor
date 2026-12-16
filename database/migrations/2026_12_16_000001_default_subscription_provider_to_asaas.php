<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('provider', 20)->default('asaas')->change();
        });

        DB::table('subscriptions')->where('provider', 'manual')->orderBy('id')->chunkById(100, function ($subscriptions) {
            foreach ($subscriptions as $subscription) {
                DB::transaction(function () use ($subscription) {
                    $updated = DB::table('subscriptions')->where('id', $subscription->id)
                        ->where('provider', 'manual')->update(['provider' => 'asaas']);
                    if (! $updated) {
                        return;
                    }
                    DB::table('audit_logs')->insert([
                        'actor_id' => null,
                        'action' => 'billing.manual_disabled',
                        'target_type' => 'App\\Models\\Organization',
                        'target_id' => $subscription->organization_id,
                        'metadata' => json_encode([
                            'reason' => 'Desativação do provedor manual de billing',
                            'source' => 'migration',
                            'previous_provider' => 'manual',
                            'new_provider' => 'asaas',
                            'subscription_id' => $subscription->id,
                        ]),
                        'created_at' => now(),
                    ]);
                });
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('provider', 20)->default('manual')->change();
        });
    }
};
