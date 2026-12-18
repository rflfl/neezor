<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_cleanup_status', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('last_deadline_missed_at')->nullable();
            $table->unsignedInteger('failures')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_cleanup_status');
    }
};
