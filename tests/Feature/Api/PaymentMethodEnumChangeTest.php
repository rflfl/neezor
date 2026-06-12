<?php

namespace Tests\Feature\Api;

use App\Models\DailyServiceEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PaymentMethodEnumChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_mysql_modify_accepts_new_values(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL-specific test: requires MySQL connection');
        }

        DailyServiceEntry::factory()->create(['payment_method' => 'credit']);
        DailyServiceEntry::factory()->create(['payment_method' => 'debit']);
        DailyServiceEntry::factory()->create(['payment_method' => 'mixed']);

        $this->assertSame(1, DailyServiceEntry::where('payment_method', 'credit')->count());
        $this->assertSame(1, DailyServiceEntry::where('payment_method', 'debit')->count());
        $this->assertSame(1, DailyServiceEntry::where('payment_method', 'mixed')->count());
    }

    public function test_mysql_modify_rejects_old_card_value(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL-specific test: requires MySQL connection');
        }

        $this->expectException(\Illuminate\Database\QueryException::class);

        DailyServiceEntry::factory()->create(['payment_method' => 'card']);
    }

    public function test_sqlite_migration_is_noop(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite-specific test');
        }

        $migration = require base_path('database/migrations/2026_06_12_000001_update_payment_method_on_daily_service_entries.php');

        $migration->down();
        $migration->up();

        $this->assertTrue(
            Schema::hasIndex('daily_service_entries', 'idx_daily_service_entries_org_status_date_method')
        );
    }

    public function test_composite_index_exists_on_daily_service_entries(): void
    {
        $this->assertTrue(
            Schema::hasIndex('daily_service_entries', 'idx_daily_service_entries_org_status_date_method')
        );
    }

    public function test_migration_is_reversible(): void
    {
        $migration = require base_path('database/migrations/2026_06_12_000001_update_payment_method_on_daily_service_entries.php');

        $this->assertTrue(
            Schema::hasIndex('daily_service_entries', 'idx_daily_service_entries_org_status_date_method')
        );

        $migration->down();

        $this->assertFalse(
            Schema::hasIndex('daily_service_entries', 'idx_daily_service_entries_org_status_date_method')
        );

        $migration->up();

        $this->assertTrue(
            Schema::hasIndex('daily_service_entries', 'idx_daily_service_entries_org_status_date_method')
        );
    }

    public function test_cash_transactions_migration_is_noop_on_sqlite(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite-specific test');
        }

        $migration = require base_path('database/migrations/2026_06_12_000002_update_payment_method_on_cash_transactions.php');

        $migration->down();
        $migration->up();

        $this->assertTrue(true);
    }
}
