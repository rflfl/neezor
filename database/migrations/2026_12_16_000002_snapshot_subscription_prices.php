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
            $table->unsignedInteger('price_cents')->nullable();
            $table->unsignedInteger('scheduled_price_cents')->nullable();
        });

        DB::table('subscriptions')->orderBy('id')->chunkById(200, function ($subscriptions) {
            $ids = $subscriptions->pluck('plan_id')->merge($subscriptions->pluck('scheduled_plan_id'))->filter()->unique();
            $prices = DB::table('plans')->whereIn('id', $ids)->pluck('price_cents', 'id');
            foreach ($subscriptions as $subscription) {
                DB::table('subscriptions')->where('id', $subscription->id)->update([
                    'price_cents' => $prices[$subscription->plan_id] ?? null,
                    'scheduled_price_cents' => $prices[$subscription->scheduled_plan_id] ?? null,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['price_cents', 'scheduled_price_cents']);
        });
    }
};
