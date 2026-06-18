<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\ExpenseCategory;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\User;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ConsentSeeder::class,
            PlanSeeder::class,
        ]);

        // Criar usuario demo
        $owner = User::factory()->create([
            'name' => 'Proprietaria Demo',
            'email' => 'owner@neezor.com',
            'password' => Hash::make('password'),
        ]);

        // Criar organization
        $organization = Organization::firstOrCreate(
            ['slug' => 'salao-demo'],
            [
                'name' => 'Salão Demo',
                'status' => 'active',
                'plan' => 'basic',
            ]
        );

        // Vincular usuario a organization
        if (! $owner->organizations()->where('organizations.id', $organization->id)->exists()) {
            $owner->organizations()->attach($organization->id, ['role' => 'admin']);
        }
        $owner->update(['current_organization_id' => $organization->id]);

        // Definir tenant atual para que factories preencham organization_id
        TenantManager::setCurrentTenant($organization);

        $this->command->info('Usuario criado: owner@neezor.com / password');

        // Criar clientes
        $customers = Customer::factory()->count(15)->create();
        $this->command->info("{$customers->count()} clientes criados");

        // Criar profissionais
        $professionals = Professional::factory()->count(5)->create();
        $this->command->info("{$professionals->count()} profissionais criados");

        // Criar categorias de servico e despesa
        $serviceCategories = ServiceCategory::factory()->count(5)->create();
        $this->command->info("{$serviceCategories->count()} categorias de servico criadas");

        ExpenseCategory::seedDefaultsForCurrentTenant();
        $expenseCategories = ExpenseCategory::all();
        $this->command->info("{$expenseCategories->count()} categorias de despesa criadas");

        // Criar servicos
        $servicesData = [
            ['name' => 'Corte Feminino', 'duration_minutes' => 60, 'price' => 80, 'professional_percentage' => 40],
            ['name' => 'Corte Masculino', 'duration_minutes' => 30, 'price' => 50, 'professional_percentage' => 40],
            ['name' => 'Coloração', 'duration_minutes' => 120, 'price' => 200, 'professional_percentage' => 35],
            ['name' => 'Mechas', 'duration_minutes' => 150, 'price' => 250, 'professional_percentage' => 35],
            ['name' => 'Escova', 'duration_minutes' => 45, 'price' => 60, 'professional_percentage' => 40],
            ['name' => 'Hidratação', 'duration_minutes' => 60, 'price' => 90, 'professional_percentage' => 40],
            ['name' => 'Progressiva', 'duration_minutes' => 180, 'price' => 300, 'professional_percentage' => 30],
            ['name' => 'Manicure', 'duration_minutes' => 45, 'price' => 45, 'professional_percentage' => 50],
            ['name' => 'Pedicure', 'duration_minutes' => 60, 'price' => 55, 'professional_percentage' => 50],
            ['name' => 'Massagem Relaxante', 'duration_minutes' => 60, 'price' => 120, 'professional_percentage' => 45],
            ['name' => 'Limpeza de Pele', 'duration_minutes' => 90, 'price' => 150, 'professional_percentage' => 40],
            ['name' => 'Design de Sobrancelhas', 'duration_minutes' => 30, 'price' => 40, 'professional_percentage' => 50],
        ];

        $services = collect();
        foreach ($servicesData as $svc) {
            $service = Service::factory()->withoutCategory()->create(array_merge($svc, [
                'salon_percentage' => 100 - $svc['professional_percentage'],
            ]));
            $service->categories()->attach($serviceCategories->random()->id);
            $services->push($service);
        }
        $this->command->info("{$services->count()} servicos criados");

        // Criar templates de pacote
        $today = Carbon::today();
        $packageTemplates = collect();
        $sessionsPerPackage = 4;
        foreach ($services->take(6) as $service) {
            $packageTemplates->push(ServicePackageTemplate::factory()->create([
                'name' => "Pacote {$service->name}",
                'sessions_quantity' => $sessionsPerPackage,
                'price' => round($service->price * $sessionsPerPackage * 0.875, 2),
                'is_active' => true,
            ]));
        }
        $this->command->info("{$packageTemplates->count()} templates de pacote criados");

        // Criar compras de pacote ativas para alguns clientes
        $packagePurchases = collect();
        foreach ($customers->take(5) as $customer) {
            $template = $packageTemplates->random();
            $packagePurchases->push(ServicePackagePurchase::factory()->create([
                'customer_id' => $customer->id,
                'package_template_id' => $template->id,
                'sessions_total' => $template->sessions_quantity,
                'sessions_remaining' => $template->sessions_quantity,
                'purchase_date' => $today->copy()->subDays(rand(0, 30))->format('Y-m-d'),
            ]));
        }
        $this->command->info("{$packagePurchases->count()} compras de pacote criadas");

        // Criar agendamentos
        $appointments = collect();

        for ($i = -20; $i <= 20; $i++) {
            $date = $today->copy()->addDays($i);
            $numAppts = rand(0, 4);

            for ($j = 0; $j < $numAppts; $j++) {
                $service = $services->random();
                $professional = $professionals->random();
                $customer = $customers->random();
                $hour = rand(8, 18);
                $minute = rand(0, 1) * 30;
                $startsAt = sprintf('%02d:%02d', $hour, $minute);
                $endsAt = Carbon::createFromFormat('H:i', $startsAt)
                    ->addMinutes((int) $service->duration_minutes)
                    ->format('H:i');

                $status = $date->isFuture() || $date->isToday()
                    ? fake()->randomElement(['scheduled', 'confirmed', 'in_progress'])
                    : fake()->randomElement(['completed', 'cancelled', 'no_show']);

                $professionalAmount = round($service->price * $service->professional_percentage / 100, 2);

                $appointments->push(Appointment::factory()->create([
                    'customer_id' => $customer->id,
                    'professional_id' => $professional->id,
                    'service_id' => $service->id,
                    'appointment_date' => $date->format('Y-m-d'),
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'status' => $status,
                    'service_price' => $service->price,
                    'professional_percentage' => $service->professional_percentage,
                    'professional_amount' => $professionalAmount,
                    'salon_amount' => $service->price - $professionalAmount,
                ]));
            }
        }
        $this->command->info("{$appointments->count()} agendamentos criados");

        // Criar caixas
        $cashRegisters = collect();
        for ($i = -15; $i <= 0; $i++) {
            $date = $today->copy()->addDays($i);
            $status = $i === 0 ? CashRegister::STATE_OPEN : CashRegister::STATE_CLOSED;
            $openingAmount = fake()->randomFloat(2, 100, 300);
            $expectedAmount = fake()->randomFloat(2, 500, 3000);

            $cashRegisters->push(CashRegister::factory()->create([
                'opened_by' => $owner->id,
                'closed_by' => $status === 'closed' ? $owner->id : null,
                'open_date' => $date->format('Y-m-d'),
                'open_time' => '08:00:00',
                'opening_amount' => $openingAmount,
                'expected_amount' => $expectedAmount,
                'counted_amount' => $status === 'closed' ? $expectedAmount + fake()->randomFloat(2, -30, 30) : null,
                'difference_amount' => $status === 'closed' ? fake()->randomFloat(2, -30, 30) : 0,
                'status' => $status,
                'closing_note' => $status === 'closed' && rand(0, 10) > 7 ? 'Diferenca no fechamento' : null,
            ]));
        }
        $this->command->info("{$cashRegisters->count()} caixas criados");

        // Criar lancamentos diarios
        $entries = collect();
        for ($i = -25; $i <= 0; $i++) {
            $date = $today->copy()->addDays($i);
            $numEntries = rand(2, 8);
            $cashRegister = $cashRegisters->firstWhere('open_date', $date->format('Y-m-d'));

            for ($j = 0; $j < $numEntries; $j++) {
                $service = $services->random();
                $professional = $professionals->random();
                $customer = $customers->random();
                $paymentStatus = fake()->randomElement(['pending', 'paid']);
                $grossAmount = $service->price + fake()->randomFloat(2, -10, 20);
                $professionalAmount = round($grossAmount * $service->professional_percentage / 100, 2);

                $entries->push(DailyServiceEntry::factory()->create([
                    'customer_id' => $customer->id,
                    'professional_id' => $professional->id,
                    'service_id' => $service->id,
                    'cash_register_id' => ($paymentStatus === 'paid' && $cashRegister) ? $cashRegister->id : null,
                    'service_date' => $date->format('Y-m-d'),
                    'gross_amount' => $grossAmount,
                    'professional_percentage' => $service->professional_percentage,
                    'professional_amount' => $professionalAmount,
                    'salon_amount' => $grossAmount - $professionalAmount,
                    'payment_status' => $paymentStatus,
                    'payment_method' => $paymentStatus === 'paid' ? fake()->randomElement(['cash', 'pix', 'card', 'mixed']) : null,
                ]));
            }
        }
        $this->command->info("{$entries->count()} lancamentos diarios criados");

        $this->command->info('');
        $this->command->info('========================================');
        $this->command->info('  SEED CONCLUIDO COM SUCESSO!');
        $this->command->info('========================================');
        $this->command->info('Login: owner@neezor.com');
        $this->command->info('Senha: password');
        $this->command->info('========================================');
    }
}
