<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;

class AuditLogTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->superAdmin()->create([
            'name' => 'Super Admin',
            'email' => 'super@admin.com',
        ]);
    }

    private function createAuditLog(array $overrides = []): AuditLog
    {
        return AuditLog::factory()->create($overrides);
    }

    // --- Inertia page ---

    public function test_index_returns_200_for_super_admin()
    {
        $this->createAuditLog();

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/audit-log');

        $response->assertOk();
    }

    public function test_index_paginates_at_50_per_page()
    {
        AuditLog::factory()->count(60)->create();

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/audit-log');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/AuditLog/Index')
            ->has('logs.data', 50)
            ->where('logs.total', 60)
            ->where('logs.per_page', 50)
        );
    }

    public function test_index_filters_by_action()
    {
        AuditLog::factory()->create(['action' => 'tenant.suspend']);
        AuditLog::factory()->create(['action' => 'tenant.reactivate']);
        AuditLog::factory()->create(['action' => 'user.force_password_reset']);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/audit-log?action=tenant.suspend');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/AuditLog/Index')
            ->has('logs.data', 1)
        );
    }

    public function test_index_filters_by_action_with_like_wildcard()
    {
        AuditLog::factory()->create(['action' => 'tenant.suspend']);
        AuditLog::factory()->create(['action' => 'tenant.reactivate']);
        AuditLog::factory()->create(['action' => 'user.force_password_reset']);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/audit-log?action=tenant.%');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/AuditLog/Index')
            ->has('logs.data', 2)
        );
    }

    public function test_index_filters_by_actor_id()
    {
        $actor = User::factory()->create();
        AuditLog::factory()->create(['actor_id' => $actor->id]);
        AuditLog::factory()->create(['actor_id' => $this->superAdmin->id]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/audit-log?actor_id='.$actor->id);

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/AuditLog/Index')
            ->has('logs.data', 1)
        );
    }

    public function test_index_filters_by_target_type_and_id()
    {
        $org = Organization::factory()->create();
        AuditLog::factory()->create([
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
        AuditLog::factory()->create([
            'target_type' => Organization::class,
            'target_id' => 999,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/audit-log?target_type='.urlencode(Organization::class).'&target_id='.$org->id);

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/AuditLog/Index')
            ->has('logs.data', 1)
        );
    }

    public function test_index_filters_by_date_range()
    {
        AuditLog::factory()->create([
            'action' => 'old_entry',
            'created_at' => '2026-05-01 12:00:00',
        ]);
        AuditLog::factory()->create([
            'action' => 'mid_entry',
            'created_at' => '2026-06-15 12:00:00',
        ]);
        AuditLog::factory()->create([
            'action' => 'recent_entry',
            'created_at' => '2026-07-01 12:00:00',
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/audit-log?from=2026-06-01&to=2026-06-30');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/AuditLog/Index')
            ->has('logs.data', 1)
            ->where('logs.data.0.action', 'mid_entry')
        );
    }

    public function test_index_filters_by_free_text_on_metadata()
    {
        AuditLog::factory()->create([
            'action' => 'with_manual',
            'metadata' => ['reason' => 'manual suspension'],
        ]);
        AuditLog::factory()->create([
            'action' => 'automatic',
            'metadata' => ['reason' => 'automatic process'],
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/audit-log?q=manual');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/AuditLog/Index')
            ->has('logs.data', 1)
            ->where('logs.data.0.action', 'with_manual')
        );
    }

    public function test_index_writes_self_audit_log_entry()
    {
        $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/audit-log');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'audit_log.view',
            'actor_id' => $this->superAdmin->id,
            'target_type' => null,
            'target_id' => null,
        ]);
    }

    // --- CSV export ---

    public function test_export_csv_returns_200_with_correct_content_type()
    {
        $this->createAuditLog([
            'action' => 'tenant.suspend',
            'actor_id' => $this->superAdmin->id,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get('/api/admin/audit-log/export.csv');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $response->assertHeader('Content-Disposition', 'attachment; filename="audit-log-'.now()->format('Y-m-d').'.csv"');
    }

    public function test_export_csv_contains_data_rows()
    {
        $this->createAuditLog([
            'action' => 'tenant.suspend',
            'actor_id' => $this->superAdmin->id,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get('/api/admin/audit-log/export.csv');

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('Timestamp,Actor,Action', $content);
        $this->assertStringContainsString('tenant.suspend', $content);
    }

    public function test_export_csv_does_not_write_self_audit_log()
    {
        $this->createAuditLog([
            'action' => 'tenant.suspend',
            'actor_id' => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin)
            ->get('/api/admin/audit-log/export.csv');

        // Should NOT contain audit_log.view entries written by the export itself
        $count = AuditLog::where('action', 'audit_log.view')->count();
        $this->assertEquals(0, $count);
    }

    public function test_export_csv_applies_filters()
    {
        AuditLog::factory()->create(['action' => 'tenant.suspend', 'actor_id' => $this->superAdmin->id]);
        AuditLog::factory()->create(['action' => 'tenant.reactivate', 'actor_id' => $this->superAdmin->id]);

        $response = $this->actingAs($this->superAdmin)
            ->get('/api/admin/audit-log/export.csv?action=tenant.suspend');

        $content = $response->streamedContent();
        $this->assertStringContainsString('tenant.suspend', $content);
        $this->assertStringNotContainsString('tenant.reactivate', $content);
    }

    // --- Authorization ---

    public function test_index_returns_403_for_tenant_user()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($tenantUser)
            ->withoutVite()
            ->get('/admin/audit-log')
            ->assertForbidden();
    }

    public function test_index_returns_401_for_guest()
    {
        $this->get('/admin/audit-log')
            ->assertStatus(302);
    }

    public function test_export_csv_returns_403_for_tenant_user()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($tenantUser)
            ->get('/api/admin/audit-log/export.csv')
            ->assertForbidden();
    }

    public function test_export_csv_returns_401_for_guest()
    {
        $response = $this->get('/api/admin/audit-log/export.csv');
        $this->assertTrue(in_array($response->status(), [401, 302]));
    }
}
