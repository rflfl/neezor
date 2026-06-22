<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropForeign(['package_purchase_id']);
            $table->dropColumn(['package_purchase_id', 'package_session_used']);
            $table->char('series_id', 36)->nullable()->after('notes');
            $table->index('series_id');
        });

        Schema::table('daily_service_entries', function (Blueprint $table) {
            $table->dropForeign(['package_purchase_id']);
            $table->dropColumn(['package_purchase_id', 'package_session_used']);
        });

        Schema::dropIfExists('service_package_usages');
        Schema::dropIfExists('service_package_purchases');
        Schema::dropIfExists('service_package_templates');
    }

    public function down(): void
    {
        Schema::create('service_package_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('sessions_quantity');
            $table->decimal('price', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'is_active']);
        });

        Schema::create('service_package_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('package_template_id')->constrained('service_package_templates')->cascadeOnDelete();
            $table->unsignedInteger('sessions_total');
            $table->unsignedInteger('sessions_remaining');
            $table->date('purchase_date');
            $table->timestamps();
            $table->index(['customer_id', 'sessions_remaining']);
        });

        Schema::create('service_package_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_purchase_id')->constrained('service_package_purchases')->cascadeOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('daily_entry_id')->nullable()->constrained('daily_service_entries')->nullOnDelete();
            $table->timestamp('used_at');
            $table->timestamp('created_at');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex(['series_id']);
            $table->dropColumn('series_id');
            $table->foreignId('package_purchase_id')->nullable()->constrained('service_package_purchases')->nullOnDelete();
            $table->boolean('package_session_used')->default(false);
        });

        Schema::table('daily_service_entries', function (Blueprint $table) {
            $table->foreignId('package_purchase_id')->nullable()->constrained('service_package_purchases')->nullOnDelete();
            $table->boolean('package_session_used')->default(false);
        });
    }
};
