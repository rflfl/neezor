<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ExpenseCategory;
use App\Models\Organization;
use App\Models\Service;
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
}
