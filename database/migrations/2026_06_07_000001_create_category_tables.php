<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 255);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'name']);
            $table->index('organization_id');
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 255);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'name']);
            $table->index('organization_id');
        });

        Schema::create('service_category_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_category_id')->constrained('service_categories')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['service_category_id', 'service_id']);
            $table->index('service_id');
        });

        Schema::create('expense_category_monthly_expense', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_category_id')->constrained('expense_categories')->cascadeOnDelete();
            $table->foreignId('monthly_expense_id')->constrained('monthly_expenses')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['expense_category_id', 'monthly_expense_id'], 'expense_category_monthly_expense_unique');
            $table->index('monthly_expense_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_category_monthly_expense');
        Schema::dropIfExists('service_category_service');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('service_categories');
    }
};
