<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_transactions', function (Blueprint $table) {
            $table->dropForeign(['cash_register_id']);
            $table->dropIndex(['organization_id', 'cash_register_id']);
            $table->dropColumn('cash_register_id');
        });

        Schema::table('daily_service_entries', function (Blueprint $table) {
            $table->dropForeign(['cash_register_id']);
            $table->dropColumn('cash_register_id');
        });

        Schema::dropIfExists('cash_registers');
    }

    public function down(): void
    {
        Schema::create('cash_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('open_date');
            $table->time('open_time');
            $table->decimal('opening_amount', 10, 2)->default(0);
            $table->decimal('expected_amount', 10, 2)->default(0);
            $table->decimal('counted_amount', 10, 2)->nullable();
            $table->decimal('difference_amount', 10, 2)->default(0);
            $table->enum('status', ['open', 'closed'])->default('open');
            $table->text('closing_note')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'open_date']);
        });

        Schema::table('cash_transactions', function (Blueprint $table) {
            $table->foreignId('cash_register_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['organization_id', 'cash_register_id']);
        });

        Schema::table('daily_service_entries', function (Blueprint $table) {
            $table->foreignId('cash_register_id')->nullable()->constrained()->nullOnDelete();
        });
    }
};
