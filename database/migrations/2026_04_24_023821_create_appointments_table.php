<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('professional_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->date('appointment_date');
            $table->time('starts_at');
            $table->time('ends_at')->nullable();
            $table->enum('status', ['scheduled', 'confirmed', 'in_progress', 'completed', 'cancelled', 'no_show'])->default('scheduled');
            $table->decimal('service_price', 10, 2);
            $table->decimal('professional_percentage', 5, 2);
            $table->decimal('professional_amount', 10, 2);
            $table->decimal('salon_amount', 10, 2);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'appointment_date']);
            $table->index(['organization_id', 'professional_id', 'appointment_date'], 'appt_org_prof_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
