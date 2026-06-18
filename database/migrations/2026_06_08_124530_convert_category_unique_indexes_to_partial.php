<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('service_categories', function ($table) {
                $table->dropUnique(['organization_id', 'name']);
            });
            Schema::table('expense_categories', function ($table) {
                $table->dropUnique(['organization_id', 'name']);
            });

            DB::statement('CREATE UNIQUE INDEX service_categories_org_name_unique ON service_categories (organization_id, name) WHERE deleted_at IS NULL');
            DB::statement('CREATE UNIQUE INDEX expense_categories_org_name_unique ON expense_categories (organization_id, name) WHERE deleted_at IS NULL');

            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE service_categories DROP INDEX service_categories_organization_id_name_unique');
            DB::statement('ALTER TABLE expense_categories DROP INDEX expense_categories_organization_id_name_unique');

            DB::statement('ALTER TABLE service_categories ADD COLUMN active_name VARCHAR(255) GENERATED ALWAYS AS (IF(deleted_at IS NULL, name, NULL)) STORED');
            DB::statement('CREATE UNIQUE INDEX service_categories_org_active_name_unique ON service_categories (organization_id, active_name)');

            DB::statement('ALTER TABLE expense_categories ADD COLUMN active_name VARCHAR(255) GENERATED ALWAYS AS (IF(deleted_at IS NULL, name, NULL)) STORED');
            DB::statement('CREATE UNIQUE INDEX expense_categories_org_active_name_unique ON expense_categories (organization_id, active_name)');

            return;
        }

        DB::statement('DROP INDEX IF EXISTS service_categories_organization_id_name_unique');
        DB::statement('DROP INDEX IF EXISTS expense_categories_organization_id_name_unique');
        DB::statement('CREATE UNIQUE INDEX service_categories_organization_id_name_unique ON service_categories (organization_id, name) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX expense_categories_organization_id_name_unique ON expense_categories (organization_id, name) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE service_categories DROP INDEX service_categories_org_active_name_unique');
            DB::statement('ALTER TABLE expense_categories DROP INDEX expense_categories_org_active_name_unique');

            Schema::table('service_categories', function ($table) {
                $table->dropColumn('active_name');
            });
            Schema::table('expense_categories', function ($table) {
                $table->dropColumn('active_name');
            });

            Schema::table('service_categories', function ($table) {
                $table->unique(['organization_id', 'name']);
            });
            Schema::table('expense_categories', function ($table) {
                $table->unique(['organization_id', 'name']);
            });

            return;
        }

        DB::statement('DROP INDEX IF EXISTS service_categories_organization_id_name_unique');
        DB::statement('DROP INDEX IF EXISTS expense_categories_organization_id_name_unique');
        DB::statement('DROP INDEX IF EXISTS service_categories_org_name_unique');
        DB::statement('DROP INDEX IF EXISTS expense_categories_org_name_unique');

        Schema::table('service_categories', function ($table) {
            $table->unique(['organization_id', 'name']);
        });
        Schema::table('expense_categories', function ($table) {
            $table->unique(['organization_id', 'name']);
        });
    }
};
