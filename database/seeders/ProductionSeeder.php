<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ProductionSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->command->info('========================================');
        $this->command->info('  PRODUCTION SEED — Neezor v0.3.0');
        $this->command->info('  Multi-tenant ready');
        $this->command->info('========================================');

        $password = Str::password(16, true, true, true, false);

        // Criar usuario admin
        $user = User::firstOrCreate(
            ['email' => 'admin@neezor.com'],
            [
                'name' => 'Administrador',
                'password' => Hash::make($password),
            ]
        );

        // Criar organization padrao
        $organization = Organization::firstOrCreate(
            ['slug' => 'salao-principal'],
            [
                'name' => 'Salão Principal',
                'status' => 'active',
                'plan' => 'basic',
            ]
        );

        // Vincular usuario a organization
        if (! $user->organizations()->where('organizations.id', $organization->id)->exists()) {
            $user->organizations()->attach($organization->id, ['role' => 'admin']);
        }

        // Definir current_organization
        $user->current_organization_id = $organization->id;
        $user->save();

        $this->command->info('Usuario criado/atualizado: admin@neezor.com');
        $this->command->info('Organization: Salão Principal (slug: salao-principal)');
        $this->command->info("Senha gerada: {$password}");
        $this->command->info('========================================');
        $this->command->warn('GUARDE A SENHA ACIMA E ALTERE-A APOS O PRIMEIRO LOGIN!');
        $this->command->info('========================================');
    }
}
