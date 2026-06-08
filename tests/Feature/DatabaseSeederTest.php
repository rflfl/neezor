<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Organization;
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
}
