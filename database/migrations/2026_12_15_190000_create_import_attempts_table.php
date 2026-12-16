<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('operation', 16);
            $table->unsignedBigInteger('attempted_at');
            $table->index(['organization_id', 'user_id', 'operation', 'attempted_at'], 'import_attempts_window');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_attempts');
    }
};
