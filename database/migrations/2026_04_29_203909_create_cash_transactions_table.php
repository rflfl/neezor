<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_register_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->enum('type', ['income', 'expense', 'withdrawal', 'supply']);
            $table->enum('payment_method', ['cash', 'pix', 'card', 'mixed'])->nullable();
            $table->decimal('amount', 10, 2);
            $table->string('description');
            $table->timestamps();

            $table->index(['organization_id', 'type']);
            $table->index(['organization_id', 'cash_register_id']);
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_transactions');
    }
};
