<?php

namespace Tests\Feature\Admin;

use App\Mail\ImpersonationMagicLink;
use App\Models\AuditLog;
use App\Models\ImpersonationToken;
use App\Models\Organization;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ImpersonationMagicLinkTest extends TestCase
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

    private function createTargetUser(): User
    {
        $user = User::factory()->create(['is_super_admin' => false]);
        $org = Organization::factory()->create();
        $user->organizations()->attach($org, ['role' => 'attendant']);

        return $user;
    }

    private function getTargetOrg(User $user): Organization
    {
        return $user->organizations()->first();
    }

    // --- Valid link flow ---

    public function test_start_returns_url_and_expires_at()
    {
        $target = $this->createTargetUser();

        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Need to help with a support ticket',
            ]);

        $response->assertOk();
        $response->assertJsonStructure(['url', 'expires_at']);
        $this->assertStringContainsString('/admin/impersonation/', $response->json('url'));
    }

    public function test_start_writes_issue_audit_log()
    {
        $target = $this->createTargetUser();

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing audit log on issue',
            ]);

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $this->superAdmin->id,
            'action' => 'user.impersonate.issue',
            'target_type' => User::class,
            'target_id' => $target->id,
        ]);
    }

    public function test_consume_valid_link_authenticates_as_target_user()
    {
        $target = $this->createTargetUser();
        $org = $this->getTargetOrg($target);

        $startResponse = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing valid consume flow',
            ]);

        $url = $startResponse->json('url');

        $consumeResponse = $this->actingAs($this->superAdmin)->get($url);
        $consumeResponse->assertRedirect('/dashboard');

        $this->assertEquals($target->id, auth()->id());
        $this->assertNotNull(session('impersonation'));
        $this->assertEquals($this->superAdmin->id, session('impersonation.actor_id'));
        $this->assertEquals($target->id, session('impersonation.target_user_id'));
    }

    public function test_consume_sets_tenant_context()
    {
        $target = $this->createTargetUser();
        $org = $this->getTargetOrg($target);

        $startResponse = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing tenant context',
            ]);

        $url = $startResponse->json('url');

        $this->actingAs($this->superAdmin)->get($url);

        $this->assertNotNull(TenantManager::getCurrentTenant());
        $this->assertEquals($org->id, TenantManager::getCurrentTenant()->id);
    }

    public function test_consume_writes_start_audit_log()
    {
        $target = $this->createTargetUser();

        $startResponse = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing audit log on start',
            ]);

        $url = $startResponse->json('url');

        $this->actingAs($this->superAdmin)->get($url);

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $this->superAdmin->id,
            'action' => 'user.impersonate.start',
            'target_type' => User::class,
            'target_id' => $target->id,
        ]);
    }

    // --- Expired link ---

    public function test_consume_expired_link_returns_403()
    {
        $plaintext = Str::random(64);
        $tokenHash = hash('sha256', $plaintext);
        $target = $this->createTargetUser();
        $org = $this->getTargetOrg($target);

        ImpersonationToken::factory()->create([
            'token_hash' => $tokenHash,
            'actor_id' => $this->superAdmin->id,
            'target_user_id' => $target->id,
            'organization_id' => $org->id,
            'expires_at' => now()->subMinutes(5),
        ]);

        $url = URL::temporarySignedRoute(
            'admin.impersonation.consume',
            now()->addMinutes(15),
            ['token' => $plaintext]
        );

        $response = $this->actingAs($this->superAdmin)->get($url);
        $response->assertStatus(403);
    }

    public function test_consume_expired_link_writes_failed_audit_log()
    {
        $plaintext = Str::random(64);
        $tokenHash = hash('sha256', $plaintext);
        $target = $this->createTargetUser();
        $org = $this->getTargetOrg($target);

        ImpersonationToken::factory()->create([
            'token_hash' => $tokenHash,
            'actor_id' => $this->superAdmin->id,
            'target_user_id' => $target->id,
            'organization_id' => $org->id,
            'expires_at' => now()->subMinutes(5),
        ]);

        $url = URL::temporarySignedRoute(
            'admin.impersonation.consume',
            now()->addMinutes(15),
            ['token' => $plaintext]
        );

        $this->actingAs($this->superAdmin)->get($url);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.impersonate.failed',
        ]);
    }

    // --- Used link ---

    public function test_consume_used_link_returns_403()
    {
        $plaintext = Str::random(64);
        $tokenHash = hash('sha256', $plaintext);
        $target = $this->createTargetUser();
        $org = $this->getTargetOrg($target);

        ImpersonationToken::factory()->used()->create([
            'token_hash' => $tokenHash,
            'actor_id' => $this->superAdmin->id,
            'target_user_id' => $target->id,
            'organization_id' => $org->id,
        ]);

        $url = URL::temporarySignedRoute(
            'admin.impersonation.consume',
            now()->addMinutes(15),
            ['token' => $plaintext]
        );

        $response = $this->actingAs($this->superAdmin)->get($url);
        $response->assertStatus(403);
    }

    public function test_consume_used_link_writes_failed_audit_log()
    {
        $plaintext = Str::random(64);
        $tokenHash = hash('sha256', $plaintext);
        $target = $this->createTargetUser();
        $org = $this->getTargetOrg($target);

        ImpersonationToken::factory()->used()->create([
            'token_hash' => $tokenHash,
            'actor_id' => $this->superAdmin->id,
            'target_user_id' => $target->id,
            'organization_id' => $org->id,
        ]);

        $url = URL::temporarySignedRoute(
            'admin.impersonation.consume',
            now()->addMinutes(15),
            ['token' => $plaintext]
        );

        $this->actingAs($this->superAdmin)->get($url);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.impersonate.failed',
        ]);
    }

    // --- Revoked link ---

    public function test_consume_revoked_link_returns_403()
    {
        $plaintext = Str::random(64);
        $tokenHash = hash('sha256', $plaintext);
        $target = $this->createTargetUser();
        $org = $this->getTargetOrg($target);

        ImpersonationToken::factory()->revoked()->create([
            'token_hash' => $tokenHash,
            'actor_id' => $this->superAdmin->id,
            'target_user_id' => $target->id,
            'organization_id' => $org->id,
        ]);

        $url = URL::temporarySignedRoute(
            'admin.impersonation.consume',
            now()->addMinutes(15),
            ['token' => $plaintext]
        );

        $response = $this->actingAs($this->superAdmin)->get($url);
        $response->assertStatus(403);
    }

    // --- Tampered signature ---

    public function test_tampered_signature_returns_403()
    {
        $target = $this->createTargetUser();

        $startResponse = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing tampered URL',
            ]);

        $url = $startResponse->json('url');

        $tamperedUrl = str_replace('expires=', 'expires=9999', $url);

        $response = $this->actingAs($this->superAdmin)->get($tamperedUrl);
        $response->assertStatus(403);
    }

    // --- No super-admin target ---

    public function test_start_rejects_super_admin_target_with_422()
    {
        $otherSuperAdmin = User::factory()->superAdmin()->create();
        $org = Organization::factory()->create();
        $otherSuperAdmin->organizations()->attach($org, ['role' => 'admin']);

        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$otherSuperAdmin->id}/impersonate", [
                'reason' => 'Trying to impersonate another super-admin',
            ]);

        $response->assertStatus(422);
    }

    // --- start returns 403 for tenant user ---

    public function test_start_returns_403_for_tenant_user()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);
        $target = $this->createTargetUser();

        $response = $this->actingAs($tenantUser)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Should not be allowed',
            ]);

        $response->assertForbidden();
    }

    // --- Exit ---

    public function test_exit_clears_tenant_and_session()
    {
        $target = $this->createTargetUser();
        $org = $this->getTargetOrg($target);

        $startResponse = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing exit',
            ]);

        $url = $startResponse->json('url');
        $this->actingAs($this->superAdmin)->get($url);

        $this->assertNotNull(TenantManager::getCurrentTenant());
        $this->assertNotNull(session('impersonation'));

        $exitResponse = $this->post('/admin/impersonation/exit');

        $exitResponse->assertRedirect('/admin/users');
        $this->assertNull(TenantManager::getCurrentTenant());
        $this->assertNull(session('impersonation'));
    }

    public function test_exit_writes_end_audit_log()
    {
        $target = $this->createTargetUser();

        $startResponse = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing exit audit log',
            ]);

        $url = $startResponse->json('url');
        $this->actingAs($this->superAdmin)->get($url);

        AuditLog::where('action', 'user.impersonate.start')->delete();

        $this->post('/admin/impersonation/exit');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.impersonate.end',
            'actor_id' => $this->superAdmin->id,
        ]);
    }

    public function test_exit_redirects_to_admin_users()
    {
        $target = $this->createTargetUser();

        $startResponse = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing exit redirect',
            ]);

        $url = $startResponse->json('url');
        $this->actingAs($this->superAdmin)->get($url);

        $response = $this->post('/admin/impersonation/exit');

        $response->assertRedirect('/admin/users');
    }

    // --- Sequential double-use (single-use enforcement) ---

    public function test_single_use_enforcement_first_succeeds_second_fails()
    {
        $target = $this->createTargetUser();

        $startResponse = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing single-use enforcement',
            ]);

        $url = $startResponse->json('url');

        $firstResponse = $this->actingAs($this->superAdmin)->get($url);
        $firstResponse->assertRedirect('/dashboard');

        $secondResponse = $this->actingAs($this->superAdmin)->get($url);
        $secondResponse->assertStatus(403);
    }

    // --- Start validates reason ---

    public function test_start_requires_reason()
    {
        $target = $this->createTargetUser();

        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", []);

        $response->assertStatus(422);
    }

    public function test_start_requires_reason_min_5_chars()
    {
        $target = $this->createTargetUser();

        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'ab',
            ]);

        $response->assertStatus(422);
    }

    // --- Actor no longer super-admin at consume time ---

    public function test_consume_fails_when_actor_no_longer_super_admin()
    {
        $plaintext = Str::random(64);
        $tokenHash = hash('sha256', $plaintext);
        $target = $this->createTargetUser();
        $org = $this->getTargetOrg($target);

        ImpersonationToken::factory()->create([
            'token_hash' => $tokenHash,
            'actor_id' => $this->superAdmin->id,
            'target_user_id' => $target->id,
            'organization_id' => $org->id,
        ]);

        $this->superAdmin->update(['is_super_admin' => false]);
        TenantManager::clearCurrentTenant();

        $url = URL::temporarySignedRoute(
            'admin.impersonation.consume',
            now()->addMinutes(15),
            ['token' => $plaintext]
        );

        $response = $this->actingAs($this->superAdmin)->get($url);
        $response->assertStatus(403);
    }

    // --- Email queueing ---

    public function test_start_with_send_by_email_true_queues_mailable()
    {
        Mail::fake();

        $target = $this->createTargetUser();

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing email queue with send_by_email',
                'send_by_email' => true,
            ]);

        Mail::assertQueued(ImpersonationMagicLink::class, function ($mail) {
            return $mail->hasTo($this->superAdmin->email);
        });
    }

    public function test_start_with_send_by_email_false_does_not_queue_mailable()
    {
        Mail::fake();

        $target = $this->createTargetUser();

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing no email when send_by_email is false',
                'send_by_email' => false,
            ]);

        Mail::assertNotQueued(ImpersonationMagicLink::class);
    }

    public function test_start_without_send_by_email_does_not_queue_mailable()
    {
        Mail::fake();

        $target = $this->createTargetUser();

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing no email when send_by_email is omitted',
            ]);

        Mail::assertNotQueued(ImpersonationMagicLink::class);
    }

    // --- Shared prop ---

    public function test_impersonation_shared_prop_is_null_when_not_impersonating()
    {
        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('impersonation', null)
        );
    }

    public function test_impersonation_shared_prop_is_populated_when_impersonating()
    {
        $target = $this->createTargetUser();
        $org = $this->getTargetOrg($target);

        $startResponse = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing shared prop population',
            ]);

        $url = $startResponse->json('url');
        $this->actingAs($this->superAdmin)->get($url);

        $response = $this->actingAs($target)
            ->withoutVite()
            ->get('/dashboard');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('impersonation.target_user_name', $target->name)
            ->where('impersonation.target_user_email', $target->email)
            ->where('impersonation.reason', 'Testing shared prop population')
            ->where('impersonation.organization_name', $org->name)
        );
    }

    // --- Banner content ---

    public function test_banner_contains_target_user_info_when_impersonating()
    {
        $target = $this->createTargetUser();
        $org = $this->getTargetOrg($target);

        $startResponse = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing banner content',
            ]);

        $url = $startResponse->json('url');
        $this->actingAs($this->superAdmin)->get($url);

        $response = $this->actingAs($target)
            ->withoutVite()
            ->get('/dashboard');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('impersonation.target_user_name', $target->name)
            ->where('impersonation.target_user_email', $target->email)
            ->where('impersonation.organization_name', $org->name)
            ->where('impersonation.reason', 'Testing banner content')
        );
    }

    public function test_exit_removes_impersonation_from_shared_props()
    {
        $target = $this->createTargetUser();

        $startResponse = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing exit removes banner',
            ]);

        $url = $startResponse->json('url');
        $this->actingAs($this->superAdmin)->get($url);

        $this->post('/admin/impersonation/exit');

        TenantManager::clearCurrentTenant();

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('impersonation', null)
        );
    }

    public function test_exit_button_posts_to_correct_route()
    {
        $this->withoutExceptionHandling();

        $target = $this->createTargetUser();

        $startResponse = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/users/{$target->id}/impersonate", [
                'reason' => 'Testing exit button route',
            ]);

        $url = $startResponse->json('url');
        $this->actingAs($this->superAdmin)->get($url);

        $response = $this->post('/admin/impersonation/exit');
        $response->assertRedirect('/admin/users');
    }
}
