<?php

namespace Tests\Feature\Api;

use App\Models\ExpenseCategory;
use App\Models\MonthlyExpense;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CategoryMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_categories_table_has_expected_columns()
    {
        $this->assertTrue(Schema::hasTable('service_categories'));

        $this->assertTrue(Schema::hasColumn('service_categories', 'id'));
        $this->assertTrue(Schema::hasColumn('service_categories', 'organization_id'));
        $this->assertTrue(Schema::hasColumn('service_categories', 'name'));
        $this->assertTrue(Schema::hasColumn('service_categories', 'created_at'));
        $this->assertTrue(Schema::hasColumn('service_categories', 'updated_at'));
        $this->assertTrue(Schema::hasColumn('service_categories', 'deleted_at'));
    }

    public function test_service_categories_has_unique_index_on_organization_id_and_name()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'service_categories'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('organization_id', $indexSql);
        $this->assertStringContainsString('name', $indexSql);
        $this->assertStringContainsString('UNIQUE', $indexSql);
    }

    public function test_service_categories_unique_index_is_partial_excluding_deleted_rows()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'service_categories' AND sql LIKE '%UNIQUE%'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('deleted_at IS NULL', $indexSql,
            'The unique index on service_categories must be a partial index excluding soft-deleted rows'
        );
    }

    public function test_service_categories_has_foreign_key_on_organization_id()
    {
        $fks = DB::select("PRAGMA foreign_key_list(service_categories)");
        $orgFk = collect($fks)->firstWhere('from', 'organization_id');
        $this->assertNotNull($orgFk);
        $this->assertEquals('organizations', $orgFk->table);
        $this->assertEquals('CASCADE', $orgFk->on_delete);
    }

    public function test_expense_categories_table_has_expected_columns()
    {
        $this->assertTrue(Schema::hasTable('expense_categories'));

        $this->assertTrue(Schema::hasColumn('expense_categories', 'id'));
        $this->assertTrue(Schema::hasColumn('expense_categories', 'organization_id'));
        $this->assertTrue(Schema::hasColumn('expense_categories', 'name'));
        $this->assertTrue(Schema::hasColumn('expense_categories', 'created_at'));
        $this->assertTrue(Schema::hasColumn('expense_categories', 'updated_at'));
        $this->assertTrue(Schema::hasColumn('expense_categories', 'deleted_at'));
    }

    public function test_expense_categories_has_unique_index_on_organization_id_and_name()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'expense_categories'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('organization_id', $indexSql);
        $this->assertStringContainsString('name', $indexSql);
        $this->assertStringContainsString('UNIQUE', $indexSql);
    }

    public function test_expense_categories_unique_index_is_partial_excluding_deleted_rows()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'expense_categories' AND sql LIKE '%UNIQUE%'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('deleted_at IS NULL', $indexSql,
            'The unique index on expense_categories must be a partial index excluding soft-deleted rows'
        );
    }

    public function test_expense_categories_has_foreign_key_on_organization_id()
    {
        $fks = DB::select("PRAGMA foreign_key_list(expense_categories)");
        $orgFk = collect($fks)->firstWhere('from', 'organization_id');
        $this->assertNotNull($orgFk);
        $this->assertEquals('organizations', $orgFk->table);
        $this->assertEquals('CASCADE', $orgFk->on_delete);
    }

    public function test_service_category_service_pivot_has_expected_columns()
    {
        $this->assertTrue(Schema::hasTable('service_category_service'));

        $this->assertTrue(Schema::hasColumn('service_category_service', 'id'));
        $this->assertTrue(Schema::hasColumn('service_category_service', 'service_category_id'));
        $this->assertTrue(Schema::hasColumn('service_category_service', 'service_id'));
        $this->assertTrue(Schema::hasColumn('service_category_service', 'created_at'));
        $this->assertTrue(Schema::hasColumn('service_category_service', 'updated_at'));
    }

    public function test_service_category_service_pivot_has_no_soft_deletes()
    {
        $this->assertFalse(Schema::hasColumn('service_category_service', 'deleted_at'));
    }

    public function test_service_category_service_pivot_has_unique_index()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'service_category_service'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('service_category_id', $indexSql);
        $this->assertStringContainsString('service_id', $indexSql);
        $this->assertStringContainsString('UNIQUE', $indexSql);
    }

    public function test_service_category_service_pivot_has_index_on_service_id()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'service_category_service'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('service_category_service_service_id_index', $indexSql);
    }

    public function test_service_category_service_pivot_has_cascade_foreign_keys()
    {
        $fks = DB::select("PRAGMA foreign_key_list(service_category_service)");

        $categoryFk = collect($fks)->firstWhere('from', 'service_category_id');
        $this->assertNotNull($categoryFk);
        $this->assertEquals('service_categories', $categoryFk->table);
        $this->assertEquals('CASCADE', $categoryFk->on_delete);

        $serviceFk = collect($fks)->firstWhere('from', 'service_id');
        $this->assertNotNull($serviceFk);
        $this->assertEquals('services', $serviceFk->table);
        $this->assertEquals('CASCADE', $serviceFk->on_delete);
    }

    public function test_expense_category_monthly_expense_pivot_has_expected_columns()
    {
        $this->assertTrue(Schema::hasTable('expense_category_monthly_expense'));

        $this->assertTrue(Schema::hasColumn('expense_category_monthly_expense', 'id'));
        $this->assertTrue(Schema::hasColumn('expense_category_monthly_expense', 'expense_category_id'));
        $this->assertTrue(Schema::hasColumn('expense_category_monthly_expense', 'monthly_expense_id'));
        $this->assertTrue(Schema::hasColumn('expense_category_monthly_expense', 'created_at'));
        $this->assertTrue(Schema::hasColumn('expense_category_monthly_expense', 'updated_at'));
    }

    public function test_expense_category_monthly_expense_pivot_has_no_soft_deletes()
    {
        $this->assertFalse(Schema::hasColumn('expense_category_monthly_expense', 'deleted_at'));
    }

    public function test_expense_category_monthly_expense_pivot_has_unique_index()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'expense_category_monthly_expense'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('expense_category_id', $indexSql);
        $this->assertStringContainsString('monthly_expense_id', $indexSql);
        $this->assertStringContainsString('UNIQUE', $indexSql);
    }

    public function test_expense_category_monthly_expense_pivot_has_index_on_monthly_expense_id()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'expense_category_monthly_expense'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('expense_category_monthly_expense_monthly_expense_id_index', $indexSql);
    }

    public function test_expense_category_monthly_expense_pivot_has_cascade_foreign_keys()
    {
        $fks = DB::select("PRAGMA foreign_key_list(expense_category_monthly_expense)");

        $categoryFk = collect($fks)->firstWhere('from', 'expense_category_id');
        $this->assertNotNull($categoryFk);
        $this->assertEquals('expense_categories', $categoryFk->table);
        $this->assertEquals('CASCADE', $categoryFk->on_delete);

        $expenseFk = collect($fks)->firstWhere('from', 'monthly_expense_id');
        $this->assertNotNull($expenseFk);
        $this->assertEquals('monthly_expenses', $expenseFk->table);
        $this->assertEquals('CASCADE', $expenseFk->on_delete);
    }

    public function test_migration_collapses_distinct_free_text_values(): void
    {
        $s1 = Service::factory()->withoutCategory()->create();
        $s1->forceFill(['category' => 'Cabelo'])->save();
        $s2 = Service::factory()->withoutCategory()->create();
        $s2->forceFill(['category' => 'cabelo'])->save();
        $s3 = Service::factory()->withoutCategory()->create();
        $s3->forceFill(['category' => ' Cabelo '])->save();

        $migration = require database_path('migrations/2026_06_08_022000_migrate_legacy_categories_to_pivots.php');
        $migration->up();

        $categories = ServiceCategory::where('name', 'Cabelo')->get();
        $this->assertCount(1, $categories);

        $this->assertEquals(3, DB::table('service_category_service')->count());

        $this->assertCount(3, Service::whereNull('category')->get());
    }

    public function test_migration_creates_default_expense_categories(): void
    {
        $migration = require database_path('migrations/2026_06_08_022000_migrate_legacy_categories_to_pivots.php');
        $migration->up();

        $defaults = [
            'Água', 'Luz', 'Aluguel', 'Internet', 'Produtos', 'Materiais',
            'Salário', 'Pró-labore', 'Marketing', 'Manutenção', 'Impostos', 'Outros',
        ];

        foreach ($defaults as $name) {
            $this->assertDatabaseHas('expense_categories', [
                'organization_id' => $this->organization->id,
                'name' => $name,
            ]);
        }
    }

    public function test_migration_links_expense_category_to_monthly_expense(): void
    {
        $expense = MonthlyExpense::factory()->withoutCategory()->create([
            'expense_date' => '2026-01-15',
            'description' => 'Conta de água',
            'amount' => 150.00,
        ]);
        $expense->forceFill(['category' => 'Água'])->save();

        $migration = require database_path('migrations/2026_06_08_022000_migrate_legacy_categories_to_pivots.php');
        $migration->up();

        $category = ExpenseCategory::where('name', 'Água')->first();
        $this->assertNotNull($category);

        $expense = MonthlyExpense::first();
        $this->assertNotNull($expense);

        $this->assertDatabaseHas('expense_category_monthly_expense', [
            'expense_category_id' => $category->id,
            'monthly_expense_id' => $expense->id,
        ]);

        $this->assertNull($expense->fresh()->category);
    }

    public function test_migration_is_idempotent(): void
    {
        $service = Service::factory()->withoutCategory()->create();
        $service->forceFill(['category' => 'Cabelo'])->save();

        $expense = MonthlyExpense::factory()->withoutCategory()->create([
            'expense_date' => '2026-01-15',
            'description' => 'Conta',
            'amount' => 100.00,
        ]);
        $expense->forceFill(['category' => 'Água'])->save();

        $migration = require database_path('migrations/2026_06_08_022000_migrate_legacy_categories_to_pivots.php');
        $migration->up();

        $serviceCatCount = ServiceCategory::count();
        $expenseCatCount = ExpenseCategory::count();
        $svcPivotCount = DB::table('service_category_service')->count();
        $expPivotCount = DB::table('expense_category_monthly_expense')->count();

        $migration2 = require database_path('migrations/2026_06_08_022000_migrate_legacy_categories_to_pivots.php');
        $migration2->up();

        $this->assertEquals($serviceCatCount, ServiceCategory::count());
        $this->assertEquals($expenseCatCount, ExpenseCategory::count());
        $this->assertEquals($svcPivotCount, DB::table('service_category_service')->count());
        $this->assertEquals($expPivotCount, DB::table('expense_category_monthly_expense')->count());
    }

    public function test_migration_preserves_original_rows(): void
    {
        $service = Service::factory()->withoutCategory()->create([
            'name' => 'Corte Teste',
        ]);
        $service->forceFill(['category' => 'Cabelo'])->save();

        $expense = MonthlyExpense::factory()->withoutCategory()->create([
            'expense_date' => '2026-01-15',
            'description' => 'Teste',
            'amount' => 100.00,
        ]);
        $expense->forceFill(['category' => 'Água'])->save();

        $idsBefore = [
            'service' => $service->id,
            'expense' => $expense->id,
        ];

        $migration = require database_path('migrations/2026_06_08_022000_migrate_legacy_categories_to_pivots.php');
        $migration->up();

        $this->assertDatabaseHas('services', ['id' => $idsBefore['service'], 'name' => 'Corte Teste']);
        $this->assertDatabaseHas('monthly_expenses', ['id' => $idsBefore['expense'], 'description' => 'Teste']);
    }

    public function test_migration_down_restores_category_column(): void
    {
        $service = Service::factory()->withoutCategory()->create();
        $service->forceFill(['category' => 'Cabelo'])->save();

        $expense = MonthlyExpense::factory()->withoutCategory()->create([
            'expense_date' => '2026-01-15',
            'description' => 'Teste',
            'amount' => 100.00,
        ]);
        $expense->forceFill(['category' => 'Água'])->save();

        $migration = require database_path('migrations/2026_06_08_022000_migrate_legacy_categories_to_pivots.php');
        $migration->up();

        $this->assertNull(Service::first()->category);
        $this->assertNull(MonthlyExpense::first()->category);

        $migration->down();

        $this->assertEquals('Cabelo', Service::first()->category);
        $this->assertEquals('Água', MonthlyExpense::first()->category);
    }

    public function test_migration_preserves_tenant_isolation_across_organizations(): void
    {
        $orgA = $this->organization;

        $orgB = \App\Models\Organization::factory()->create();

        \App\Services\TenantManager::setCurrentTenant($orgA);
        $expenseA = MonthlyExpense::factory()->withoutCategory()->create([
            'expense_date' => '2026-01-15',
            'description' => 'Org A water',
            'amount' => 100.00,
        ]);
        $expenseA->forceFill(['category' => 'Água'])->save();

        \App\Services\TenantManager::setCurrentTenant($orgB);
        $expenseB = MonthlyExpense::factory()->withoutCategory()->create([
            'expense_date' => '2026-01-16',
            'description' => 'Org B water',
            'amount' => 200.00,
        ]);
        $expenseB->forceFill(['category' => 'Água'])->save();

        $migration = require database_path('migrations/2026_06_08_022000_migrate_legacy_categories_to_pivots.php');
        $migration->up();

        \App\Services\TenantManager::setCurrentTenant($orgA);
        $orgAExpense = MonthlyExpense::where('description', 'Org A water')->first();
        $this->assertNotNull($orgAExpense);
        $orgACategory = $orgAExpense->categories()->first();
        $this->assertNotNull($orgACategory, 'Org A expense should be linked to a category');
        $this->assertEquals('Água', $orgACategory->name);
        $this->assertEquals($orgA->id, $orgACategory->organization_id);

        \App\Services\TenantManager::setCurrentTenant($orgB);
        $orgBExpense = MonthlyExpense::where('description', 'Org B water')->first();
        $this->assertNotNull($orgBExpense);
        $orgBCategory = $orgBExpense->categories()->first();
        $this->assertNotNull($orgBCategory, 'Org B expense should be linked to a category');
        $this->assertEquals('Água', $orgBCategory->name);
        $this->assertEquals($orgB->id, $orgBCategory->organization_id);

        $this->assertNotEquals(
            $orgACategory->id,
            $orgBCategory->id,
            'Each organization must keep its own ExpenseCategory record'
        );

        \App\Services\TenantManager::setCurrentTenant($orgA);
    }
}
