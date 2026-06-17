<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ExpenseCategory;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_canonical_default_expense_categories(): void
    {
        Artisan::call('db:seed', ['--class' => DatabaseSeeder::class]);

        $demoOrg = Organization::where('slug', 'salao-demo')->first();
        $this->assertNotNull($demoOrg);

        foreach (ExpenseCategory::DEFAULTS as $name) {
            $this->assertDatabaseHas('expense_categories', [
                'organization_id' => $demoOrg->id,
                'name' => $name,
            ]);
        }
    }

    public function test_seeder_expense_categories_count_matches_defaults(): void
    {
        Artisan::call('db:seed', ['--class' => DatabaseSeeder::class]);

        $demoOrg = Organization::where('slug', 'salao-demo')->first();
        $this->assertNotNull($demoOrg);

        $count = ExpenseCategory::where('organization_id', $demoOrg->id)->count();
        $this->assertEquals(count(ExpenseCategory::DEFAULTS), $count);
    }

    public function test_seeder_produces_ends_at_after_start_at_for_sub_hour_services(): void
    {
        Artisan::call('db:seed', ['--class' => DatabaseSeeder::class]);

        $subHour = Service::whereIn('duration_minutes', [30, 45])->get();
        if ($subHour->isEmpty()) {
            $this->markTestSkipped('No sub-hour services in seed data.');
        }

        $subHourIds = $subHour->pluck('id')->all();

        $bad = Appointment::whereIn('service_id', $subHourIds)
            ->whereColumn('ends_at', 'starts_at')
            ->count();

        $this->assertSame(0, $bad, 'Seeder must not produce appointments with ends_at == starts_at for sub-hour services.');
    }

    public function test_seeder_creates_service_package_templates(): void
    {
        Artisan::call('db:seed', ['--class' => DatabaseSeeder::class]);

        $demoOrg = Organization::where('slug', 'salao-demo')->first();
        $this->assertNotNull($demoOrg);

        $this->assertGreaterThan(
            0,
            ServicePackageTemplate::where('organization_id', $demoOrg->id)->where('is_active', true)->count(),
            'Seeder must create at least one active ServicePackageTemplate so the F2 journey is exercisable on a fresh install.'
        );
    }

    public function test_seeder_creates_active_service_package_purchases(): void
    {
        Artisan::call('db:seed', ['--class' => DatabaseSeeder::class]);

        $demoOrg = Organization::where('slug', 'salao-demo')->first();
        $this->assertNotNull($demoOrg);

        $activeCount = ServicePackagePurchase::where('organization_id', $demoOrg->id)
            ->where('sessions_remaining', '>', 0)
            ->count();

        $this->assertGreaterThan(
            0,
            $activeCount,
            'Seeder must create at least one active ServicePackagePurchase (sessions_remaining > 0) so the F2 toggle appears in /agenda.'
        );
    }
}
