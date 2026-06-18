<?php

namespace Tests\Unit\Services\Admin;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLoggerTest extends TestCase
{
    use RefreshDatabase;

    private AuditLogger $logger;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        TenantManager::clearCurrentTenant();

        $this->logger = new AuditLogger;
        $this->actor = User::factory()->create();
    }

    public function test_log_creates_row_with_actor_action_target_and_metadata(): void
    {
        $org = Organization::factory()->create();

        $entry = $this->logger->log($this->actor, 'tenant.suspend', $org, [
            'reason' => 'test suspension',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'id' => $entry->id,
            'actor_id' => $this->actor->id,
            'action' => 'tenant.suspend',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $metadata = $entry->metadata;
        $this->assertEquals('test suspension', $metadata['reason']);
    }

    public function test_log_with_null_actor_and_null_target(): void
    {
        $entry = $this->logger->log(null, 'system.event', null, []);

        $this->assertDatabaseHas('audit_logs', [
            'id' => $entry->id,
            'actor_id' => null,
            'action' => 'system.event',
            'target_type' => null,
            'target_id' => null,
        ]);
    }

    public function test_log_adds_ip_and_user_agent_when_request_available(): void
    {
        $request = Request::create('/test', 'GET', [], [], [], [
            'REMOTE_ADDR' => '192.168.1.100',
            'HTTP_USER_AGENT' => 'TestBrowser/1.0',
        ]);
        $this->app->instance('request', $request);

        $entry = $this->logger->log($this->actor, 'user.login', null, []);

        $this->assertEquals('192.168.1.100', $entry->ip);
        $this->assertEquals('TestBrowser/1.0', $entry->user_agent);
        $this->assertArrayNotHasKey('ip', $entry->metadata);
        $this->assertArrayNotHasKey('user_agent', $entry->metadata);
    }

    public function test_log_always_sets_ip_and_user_agent_from_request(): void
    {
        $entry = $this->logger->log($this->actor, 'system.event', null, []);

        $this->assertIsString($entry->ip);
        $this->assertIsString($entry->user_agent);
        $this->assertArrayNotHasKey('ip', $entry->metadata);
        $this->assertArrayNotHasKey('user_agent', $entry->metadata);
    }

    public function test_audit_log_model_is_not_guarded(): void
    {
        $entry = AuditLog::create([
            'actor_id' => $this->actor->id,
            'action' => 'test.action',
            'metadata' => ['key' => 'value'],
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'id' => $entry->id,
            'action' => 'test.action',
        ]);
    }

    public function test_audit_log_does_not_have_updated_at(): void
    {
        $entry = $this->logger->log($this->actor, 'test.action', null, []);

        $this->assertNull($entry->updated_at);
        $this->assertArrayNotHasKey('updated_at', $entry->getAttributes());
    }

    public function test_log_is_safe_within_transaction(): void
    {
        $org = Organization::factory()->create();

        $entry = DB::transaction(function () use ($org) {
            return $this->logger->log($this->actor, 'tenant.suspend', $org, [
                'reason' => 'inside transaction',
            ]);
        });

        $this->assertDatabaseHas('audit_logs', [
            'id' => $entry->id,
            'action' => 'tenant.suspend',
        ]);
        $this->assertEquals('inside transaction', $entry->metadata['reason']);
    }

    public function test_super_admin_actor_returns_auth_user_when_no_impersonation(): void
    {
        auth()->login($this->actor);

        $resolved = AuditLogger::superAdminActor();

        $this->assertNotNull($resolved);
        $this->assertTrue($resolved->is($this->actor));
    }

    public function test_super_admin_actor_returns_null_when_no_auth_and_no_session(): void
    {
        auth()->logout();

        $this->assertNull(AuditLogger::superAdminActor());
    }

    public function test_super_admin_actor_returns_session_actor_when_impersonating(): void
    {
        $superAdmin = User::factory()->create(['is_super_admin' => true]);
        $target = User::factory()->create();

        auth()->login($target);

        session(['impersonation' => [
            'actor_id' => $superAdmin->id,
            'target_user_id' => $target->id,
        ]]);

        $resolved = AuditLogger::superAdminActor();

        $this->assertNotNull($resolved);
        $this->assertTrue($resolved->is($superAdmin));
        $this->assertFalse($resolved->is($target));
    }

    public function test_super_admin_actor_falls_back_to_auth_when_session_actor_id_is_deleted(): void
    {
        $superAdmin = User::factory()->create(['is_super_admin' => true]);
        $target = User::factory()->create();

        auth()->login($target);

        $deletedId = $superAdmin->id;
        $superAdmin->delete();

        session(['impersonation' => [
            'actor_id' => $deletedId,
            'target_user_id' => $target->id,
        ]]);

        $resolved = AuditLogger::superAdminActor();

        $this->assertNotNull($resolved);
        $this->assertTrue($resolved->is($target));
    }
}
