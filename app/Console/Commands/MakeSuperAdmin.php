<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;

class MakeSuperAdmin extends Command
{
    protected $signature = 'make:super-admin {email} {--revoke}';

    protected $description = 'Promote (or demote) a user to super-admin';

    public function handle(): int
    {
        $email = $this->argument('email');
        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("User with email '{$email}' not found.");

            return Command::FAILURE;
        }

        $revoke = (bool) $this->option('revoke');
        $user->is_super_admin = ! $revoke;
        $user->save();

        AuditLog::create([
            'actor_id' => null,
            'action' => $revoke ? 'super_admin.revoke' : 'super_admin.grant',
            'target_type' => User::class,
            'target_id' => $user->id,
            'ip' => null,
            'user_agent' => null,
            'metadata' => [
                'target_email' => $user->email,
                'new_value' => (bool) $user->is_super_admin,
                'cli_user' => get_current_user() ?: null,
                'hostname' => gethostname() ?: null,
                'argv' => $_SERVER['argv'] ?? null,
                'pid' => getmypid() ?: null,
            ],
        ]);

        if ($revoke) {
            $this->info("Super-admin privileges have been revoked for '{$user->email}'.");
        } else {
            $this->info("User '{$user->email}' is now a super-admin.");
        }

        return Command::SUCCESS;
    }
}
