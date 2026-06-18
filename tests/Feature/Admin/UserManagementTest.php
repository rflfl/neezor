<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        TenantManager::clearCurrentTenant();

        $this->superAdmin = User::factory()->superAdmin()->create([
            'name' => 'Super Admin',
            'email' => 'super@admin.com',
        ]);
    }

    // --- Inertia pages ---

    public function test_index_returns_200_for_super_admin()
    {
        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/users');

        $response->assertOk();
    }

    public function test_index_lists_users_from_multiple_orgs()
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();

        $userA = User::factory()->create(['name' => 'User A']);
        $userB = User::factory()->create(['name' => 'User B']);

        $orgA->users()->attach($userA, ['role' => 'admin']);
        $orgB->users()->attach($userB, ['role' => 'attendant']);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/users');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Users/Index')
            ->has('users.data', 3) // superAdmin + userA + userB
        );
    }

    public function test_index_supports_search_by_email()
    {
        User::factory()->create(['name' => 'Target User', 'email' => 'target@example.com']);
        User::factory()->create(['name' => 'Other User', 'email' => 'other@example.com']);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/users?q=target@example.com');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Users/Index')
            ->has('users.data', 1)
        );
    }

    public function test_index_supports_search_by_name()
    {
        User::factory()->create(['name' => 'Unique Person Name']);
        User::factory()->create(['name' => 'Other Name']);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/users?q=Unique');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Users/Index')
            ->has('users.data', 1)
        );
    }

    public function test_show_returns_200_for_super_admin()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get("/admin/users/{$user->id}");

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Users/Show')
        );
    }

    public function test_show_displays_organizations_and_activity()
    {
        $user = User::factory()->create(['name' => 'Detail User']);
        $org = Organization::factory()->create(['name' => 'Test Org']);
        $org->users()->attach($user, ['role' => 'attendant']);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get("/admin/users/{$user->id}");

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Users/Show')
            ->has('user')
            ->has('recent_activity')
        );
    }

    // --- State-changing action: force password reset ---

    public function test_force_password_reset_sends_email_and_writes_audit_log()
    {
        Notification::fake();

        $user = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$user->id}/force-password-reset", [
                'reason' => 'Suspected account compromise',
            ])
            ->assertOk()
            ->assertJson(['message' => 'Password reset link sent successfully.']);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.force_password_reset',
            'target_type' => User::class,
            'target_id' => $user->id,
            'actor_id' => $this->superAdmin->id,
        ]);

        $log = AuditLog::where('action', 'user.force_password_reset')
            ->where('target_id', $user->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertArrayHasKey('reason', $log->metadata);
        $this->assertSame('Suspected account compromise', $log->metadata['reason']);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_force_password_reset_returns_403_for_super_admin_target()
    {
        $otherSuperAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$otherSuperAdmin->id}/force-password-reset", [
                'reason' => 'Trying to reset another super-admin',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.force_password_reset',
        ]);
    }

    // --- Authorization ---

    public function test_force_password_reset_returns_403_for_tenant_user()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);
        $targetUser = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($tenantUser)
            ->postJson("/api/admin/users/{$targetUser->id}/force-password-reset", [
                'reason' => 'Should not be allowed',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.force_password_reset',
        ]);
    }

    public function test_force_password_reset_returns_401_for_guest()
    {
        $user = User::factory()->create();

        $this->postJson("/api/admin/users/{$user->id}/force-password-reset", [
            'reason' => 'Guest attempt',
        ])
            ->assertUnauthorized();
    }

    public function test_inertia_pages_return_403_for_tenant_user()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($tenantUser)
            ->withoutVite()
            ->get('/admin/users')
            ->assertForbidden();

        $user = User::factory()->create();

        $this->actingAs($tenantUser)
            ->withoutVite()
            ->get("/admin/users/{$user->id}")
            ->assertForbidden();
    }

    // --- Transaction atomicity ---

    public function test_force_password_reset_does_not_write_audit_log_when_password_reset_fails()
    {
        $user = User::factory()->create(['is_super_admin' => false]);

        $broker = $this->createMock(PasswordBroker::class);
        $broker->expects($this->once())
            ->method('sendResetLink')
            ->will($this->throwException(new \RuntimeException('Mail failure')));

        Password::shouldReceive('broker')
            ->andReturn($broker);

        try {
            $this->actingAs($this->superAdmin)
                ->postJson("/api/admin/users/{$user->id}/force-password-reset", [
                    'reason' => 'Reset attempt with broker failure',
                ]);
        } catch (\RuntimeException) {
            // Expected
        }

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.force_password_reset',
        ]);
    }

    // --- FormRequest validation (Issue 004) ---

    public function test_force_password_reset_requires_reason()
    {
        Notification::fake();
        $user = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$user->id}/force-password-reset", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.force_password_reset',
        ]);
        Notification::assertNothingSent();
    }

    public function test_force_password_reset_rejects_empty_reason()
    {
        Notification::fake();
        $user = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$user->id}/force-password-reset", [
                'reason' => '',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.force_password_reset',
        ]);
        Notification::assertNothingSent();
    }

    public function test_force_password_reset_rejects_reason_shorter_than_5_chars()
    {
        Notification::fake();
        $user = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$user->id}/force-password-reset", [
                'reason' => 'ab',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.force_password_reset',
        ]);
        Notification::assertNothingSent();
    }

    public function test_force_password_reset_rejects_reason_longer_than_250_chars()
    {
        Notification::fake();
        $user = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$user->id}/force-password-reset", [
                'reason' => str_repeat('a', 251),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.force_password_reset',
        ]);
        Notification::assertNothingSent();
    }

    public function test_force_password_reset_does_not_apply_default_reason()
    {
        Notification::fake();
        $user = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$user->id}/force-password-reset", [
                'reason' => 'User reported phishing email',
            ])
            ->assertOk();

        $log = AuditLog::where('action', 'user.force_password_reset')
            ->where('target_id', $user->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('User reported phishing email', $log->metadata['reason']);
        $this->assertNotSame('Force password reset by super-admin.', $log->metadata['reason']);
    }
}
