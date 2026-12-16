<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entity_type', 16);
            $table->string('format', 8);
            $table->string('state', 16);
            $table->unsignedInteger('revision');
            $table->string('file_hash', 64);
            $table->string('revision_hash', 64);
            $table->string('sheet_name')->nullable();
            $table->string('private_path')->nullable();
            $table->json('counts');
            $table->json('entitlements');
            $table->json('summary')->nullable();
            $table->string('failure_code')->nullable();
            $table->timestamp('uploaded_at');
            $table->timestamp('expires_at');
            $table->timestamp('purge_at')->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'id']);
        });
        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('import_id')->constrained('imports')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->unsignedInteger('line_number');
            $table->string('classification', 16);
            $table->json('values');
            $table->json('reasons');
            $table->unique(['import_id', 'revision', 'line_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('imports');
    }
};
