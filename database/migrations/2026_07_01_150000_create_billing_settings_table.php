<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_settings', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->text('api_key_encrypted');
            $table->boolean('sandbox')->default(true);
            $table->text('webhook_access_token_encrypted');
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('billing_settings')->insert([
            'id' => 1,
            'api_key_encrypted' => '',
            'sandbox' => true,
            'webhook_access_token_encrypted' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_settings');
    }
};
