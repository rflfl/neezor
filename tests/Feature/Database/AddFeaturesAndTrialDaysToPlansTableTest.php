<?php

namespace Tests\Feature\Database;

use App\Models\Plan;
use App\Support\Billing\PlanDefaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AddFeaturesAndTrialDaysToPlansTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_trial_days_default_tracks_plan_defaults_basic(): void
    {
        $columns = Schema::getColumns('plans');

        $trialDaysColumn = collect($columns)->firstWhere('name', 'trial_days');

        $this->assertNotNull($trialDaysColumn, 'plans.trial_days column must exist after migrations run.');
        $this->assertSame(
            PlanDefaults::BASIC['trial_days'],
            $this->normalizeColumnDefault($trialDaysColumn['default']),
            'Migration default for plans.trial_days must equal PlanDefaults::BASIC[\'trial_days\'].'
        );
    }

    public function test_inserting_plan_without_trial_days_uses_migration_default(): void
    {
        Plan::create([
            'slug' => 'unseeded',
            'name' => 'Unseeded',
            'price_cents' => 100,
            'description' => 'Inserted without specifying trial_days',
        ]);

        $stored = DB::table('plans')->where('slug', 'unseeded')->value('trial_days');

        $this->assertSame(
            PlanDefaults::BASIC['trial_days'],
            (int) $stored,
            'A plan inserted without trial_days must inherit the canonical launch value from the migration default.'
        );

        $this->assertDatabaseHas('plans', [
            'slug' => 'unseeded',
            'trial_days' => PlanDefaults::BASIC['trial_days'],
        ]);
    }

    public function test_trial_days_default_matches_inserted_row(): void
    {
        $declaredDefault = collect(Schema::getColumns('plans'))
            ->firstWhere('name', 'trial_days')['default'];

        Plan::create([
            'slug' => 'default-check',
            'name' => 'Default Check',
            'price_cents' => 100,
        ]);

        $stored = DB::table('plans')->where('slug', 'default-check')->value('trial_days');

        $this->assertSame($this->normalizeColumnDefault($declaredDefault), (int) $stored);
    }

    private function normalizeColumnDefault(mixed $default): int
    {
        if ($default === null) {
            return 0;
        }

        $trimmed = trim((string) $default, "' \t\n\r\0\x0B\"");

        return (int) $trimmed;
    }
}
