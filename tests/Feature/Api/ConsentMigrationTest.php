<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ConsentMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_consent_logs_table_has_all_required_columns()
    {
        $this->assertTrue(Schema::hasColumn('consent_logs', 'id'));
        $this->assertTrue(Schema::hasColumn('consent_logs', 'user_id'));
        $this->assertTrue(Schema::hasColumn('consent_logs', 'organization_id'));
        $this->assertTrue(Schema::hasColumn('consent_logs', 'consent_type'));
        $this->assertTrue(Schema::hasColumn('consent_logs', 'version'));
        $this->assertTrue(Schema::hasColumn('consent_logs', 'ip_address'));
        $this->assertTrue(Schema::hasColumn('consent_logs', 'user_agent'));
        $this->assertTrue(Schema::hasColumn('consent_logs', 'accepted_at'));
        $this->assertTrue(Schema::hasColumn('consent_logs', 'created_at'));
        $this->assertTrue(Schema::hasColumn('consent_logs', 'updated_at'));
        $this->assertTrue(Schema::hasColumn('consent_logs', 'deleted_at'));
    }

    public function test_consent_logs_has_composite_index_on_user_id_and_consent_type()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'consent_logs'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('user_id', $indexSql);
        $this->assertStringContainsString('consent_type', $indexSql);
    }

    public function test_consent_logs_has_composite_index_on_user_id_and_accepted_at()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'consent_logs'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('user_id', $indexSql);
        $this->assertStringContainsString('accepted_at', $indexSql);
    }

    public function test_consent_logs_has_foreign_key_on_user_id()
    {
        $fks = DB::select("PRAGMA foreign_key_list(consent_logs)");
        $userFk = collect($fks)->firstWhere('from', 'user_id');
        $this->assertNotNull($userFk);
        $this->assertEquals('users', $userFk->table);
        $this->assertEquals('CASCADE', $userFk->on_delete);
    }

    public function test_consent_logs_has_nullable_foreign_key_on_organization_id()
    {
        $fks = DB::select("PRAGMA foreign_key_list(consent_logs)");
        $orgFk = collect($fks)->firstWhere('from', 'organization_id');
        $this->assertNotNull($orgFk);
        $this->assertEquals('organizations', $orgFk->table);
        $this->assertEquals('SET NULL', $orgFk->on_delete);
    }

    public function test_consent_logs_has_soft_deletes_column()
    {
        $this->assertTrue(Schema::hasColumn('consent_logs', 'deleted_at'));
    }

    public function test_config_table_has_all_required_columns()
    {
        $this->assertTrue(Schema::hasColumn('config', 'id'));
        $this->assertTrue(Schema::hasColumn('config', 'key'));
        $this->assertTrue(Schema::hasColumn('config', 'value'));
        $this->assertTrue(Schema::hasColumn('config', 'created_at'));
        $this->assertTrue(Schema::hasColumn('config', 'updated_at'));
    }

    public function test_config_has_unique_index_on_key_column()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'config'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('key', $indexSql);
        $this->assertStringContainsString('UNIQUE', $indexSql);
    }

    public function test_config_value_is_string_column()
    {
        $columns = DB::select("PRAGMA table_info(config)");
        $valueCol = collect($columns)->firstWhere('name', 'value');
        $this->assertNotNull($valueCol);
        $this->assertMatchesRegularExpression('/(varchar|text|string)/i', $valueCol->type);
    }
}
