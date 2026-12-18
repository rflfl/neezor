<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_activation', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('first_completion_state', 24);
            $table->timestamp('first_completed_at')->nullable();
            // Losing the appointment or the user must not erase the milestone.
            $table->foreignId('first_appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->timestamp('public_link_accessed_at')->nullable();
            $table->foreignId('public_link_accessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_activation');
    }
};
