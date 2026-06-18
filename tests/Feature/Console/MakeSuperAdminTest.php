<?php

namespace Tests\Feature\Console;

use App\Console\Commands\MakeSuperAdmin;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Console\Exception\RuntimeException;
use Tests\TestCase;

class MakeSuperAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_has_correct_signature(): void
    {
        $command = $this->app->make(MakeSuperAdmin::class);

        $this->assertEquals('make:super-admin', $command->getName());
        $this->assertTrue($command->getDefinition()->hasArgument('email'));
        $this->assertTrue($command->getDefinition()->hasOption('revoke'));
    }

    public function test_promotes_user_to_super_admin(): void
    {
        $user = User::factory()->create(['is_super_admin' => false]);

        $this->artisan('make:super-admin', ['email' => $user->email])
            ->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'email' => $user->email,
            'is_super_admin' => true,
        ]);
    }

    public function test_revoke_demotes_super_admin(): void
    {
        $user = User::factory()->create(['is_super_admin' => true]);

        $this->artisan('make:super-admin', ['email' => $user->email, '--revoke' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'email' => $user->email,
            'is_super_admin' => false,
        ]);
    }

    public function test_fails_gracefully_when_user_not_found(): void
    {
        $this->artisan('make:super-admin', ['email' => 'nobody@example.com'])
            ->assertFailed()
            ->expectsOutputToContain('not found');
    }

    public function test_fails_when_no_email_provided(): void
    {
        $this->expectException(RuntimeException::class);

        $this->artisan('make:super-admin');
    }

    public function test_writes_audit_log_on_grant(): void
    {
        $user = User::factory()->create(['is_super_admin' => false]);

        $this->artisan('make:super-admin', ['email' => $user->email])
            ->assertSuccessful();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'super_admin.grant',
            'actor_id' => null,
            'target_type' => User::class,
            'target_id' => $user->id,
        ]);
    }

    public function test_writes_audit_log_on_revoke(): void
    {
        $user = User::factory()->create(['is_super_admin' => true]);

        $this->artisan('make:super-admin', ['email' => $user->email, '--revoke' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'super_admin.revoke',
            'actor_id' => null,
            'target_type' => User::class,
            'target_id' => $user->id,
        ]);
    }

    public function test_audit_log_metadata_includes_cli_user_and_hostname(): void
    {
        $user = User::factory()->create(['is_super_admin' => false]);

        $this->artisan('make:super-admin', ['email' => $user->email])
            ->assertSuccessful();

        $log = AuditLog::where('action', 'super_admin.grant')
            ->where('target_id', $user->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($user->email, $log->metadata['target_email']);
        $this->assertTrue($log->metadata['new_value']);
        $this->assertArrayHasKey('cli_user', $log->metadata);
        $this->assertArrayHasKey('hostname', $log->metadata);
        $this->assertArrayHasKey('argv', $log->metadata);
        $this->assertArrayHasKey('pid', $log->metadata);
    }
}
