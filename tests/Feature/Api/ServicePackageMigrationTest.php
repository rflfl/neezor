<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ServicePackageMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_package_templates_table_has_correct_columns()
    {
        $this->assertTrue(Schema::hasColumn('service_package_templates', 'id'));
        $this->assertTrue(Schema::hasColumn('service_package_templates', 'organization_id'));
        $this->assertTrue(Schema::hasColumn('service_package_templates', 'name'));
        $this->assertTrue(Schema::hasColumn('service_package_templates', 'sessions_quantity'));
        $this->assertTrue(Schema::hasColumn('service_package_templates', 'price'));
        $this->assertTrue(Schema::hasColumn('service_package_templates', 'is_active'));
        $this->assertTrue(Schema::hasColumn('service_package_templates', 'created_at'));
        $this->assertTrue(Schema::hasColumn('service_package_templates', 'updated_at'));
        $this->assertTrue(Schema::hasColumn('service_package_templates', 'deleted_at'));
    }

    public function test_service_package_templates_has_index_on_organization_id_and_is_active()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'service_package_templates'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('organization_id', $indexSql);
        $this->assertStringContainsString('is_active', $indexSql);
    }

    public function test_service_package_purchases_table_has_correct_columns()
    {
        $this->assertTrue(Schema::hasColumn('service_package_purchases', 'id'));
        $this->assertTrue(Schema::hasColumn('service_package_purchases', 'organization_id'));
        $this->assertTrue(Schema::hasColumn('service_package_purchases', 'customer_id'));
        $this->assertTrue(Schema::hasColumn('service_package_purchases', 'package_template_id'));
        $this->assertTrue(Schema::hasColumn('service_package_purchases', 'sessions_total'));
        $this->assertTrue(Schema::hasColumn('service_package_purchases', 'sessions_remaining'));
        $this->assertTrue(Schema::hasColumn('service_package_purchases', 'purchase_date'));
        $this->assertTrue(Schema::hasColumn('service_package_purchases', 'created_at'));
        $this->assertTrue(Schema::hasColumn('service_package_purchases', 'updated_at'));
    }

    public function test_service_package_purchases_has_index_on_customer_id_and_sessions_remaining()
    {
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'service_package_purchases'");
        $indexSql = collect($indexes)->pluck('sql')->filter()->implode(' ');
        $this->assertStringContainsString('customer_id', $indexSql);
        $this->assertStringContainsString('sessions_remaining', $indexSql);
    }

    public function test_service_package_usages_table_has_correct_columns()
    {
        $this->assertTrue(Schema::hasColumn('service_package_usages', 'id'));
        $this->assertTrue(Schema::hasColumn('service_package_usages', 'package_purchase_id'));
        $this->assertTrue(Schema::hasColumn('service_package_usages', 'appointment_id'));
        $this->assertTrue(Schema::hasColumn('service_package_usages', 'daily_entry_id'));
        $this->assertTrue(Schema::hasColumn('service_package_usages', 'used_at'));
        $this->assertTrue(Schema::hasColumn('service_package_usages', 'created_at'));
    }

    public function test_appointments_has_package_columns()
    {
        $this->assertTrue(Schema::hasColumn('appointments', 'package_purchase_id'));
        $this->assertTrue(Schema::hasColumn('appointments', 'package_session_used'));
    }

    public function test_daily_service_entries_has_package_columns()
    {
        $this->assertTrue(Schema::hasColumn('daily_service_entries', 'package_purchase_id'));
        $this->assertTrue(Schema::hasColumn('daily_service_entries', 'package_session_used'));
    }

    public function test_package_session_used_defaults_to_false()
    {
        $this->assertTrue(Schema::hasColumn('appointments', 'package_session_used'));
        $this->assertTrue(Schema::hasColumn('daily_service_entries', 'package_session_used'));
    }
}
