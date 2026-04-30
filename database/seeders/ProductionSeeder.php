<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ProductionSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->command->info('========================================');
        $this->command->info('  PRODUCTION SEED — Nezor v0.3.0');
        $this->command->info('  Multi-tenant ready');
        $this->command->info('========================================');

        // Criar usuario admin
        $user = User::firstOrCreate(
            ['email' => 'admin@nezor.com'],
            [
                'name' => 'Administrador',
                'password' => Hash::make('nezor2026'),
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
        if (!$user->organizations()->where('organizations.id', $organization->id)->exists()) {
            $user->organizations()->attach($organization->id, ['role' => 'admin']);
        }

        // Definir current_organization
        $user->current_organization_id = $organization->id;
        $user->save();

        $this->command->info("Usuario criado/atualizado: admin@nezor.com");
        $this->command->info("Organization: Salão Principal (slug: salao-principal)");
        $this->command->info('Senha: nezor2026');
        $this->command->info('========================================');
        $this->command->warn('ALTERE A SENHA APOS O PRIMEIRO LOGIN!');
        $this->command->info('========================================');
    }
}
