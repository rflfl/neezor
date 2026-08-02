<?php

namespace Tests\Feature\Database;

use App\Models\Plan;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class PlanSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_inserts_three_launch_plans(): void
    {
        $this->seed(PlanSeeder::class);

        $this->assertSame(3, Plan::count());
        $this->assertDatabaseHas('plans', ['slug' => 'basic']);
        $this->assertDatabaseHas('plans', ['slug' => 'pro']);
        $this->assertDatabaseHas('plans', ['slug' => 'enterprise']);
    }

    public function test_basic_plan_has_launch_price_and_caps(): void
    {
        $this->seed(PlanSeeder::class);

        $basic = Plan::where('slug', 'basic')->first();

        $this->assertSame(5990, $basic->price_cents);
        $this->assertSame(14, $basic->trial_days);
        $this->assertSame(100, $basic->features->max_customers);
        $this->assertSame(5, $basic->features->max_professionals);
        $this->assertSame(3, $basic->features->max_users);
        $this->assertSame(20, $basic->features->max_services);
    }

    public function test_pro_plan_has_launch_price_and_caps(): void
    {
        $this->seed(PlanSeeder::class);

        $pro = Plan::where('slug', 'pro')->first();

        $this->assertSame(14990, $pro->price_cents);
        $this->assertSame(14, $pro->trial_days);
        $this->assertSame(1000, $pro->features->max_customers);
        $this->assertSame(25, $pro->features->max_professionals);
        $this->assertSame(10, $pro->features->max_users);
        $this->assertSame(100, $pro->features->max_services);
    }

    public function test_enterprise_plan_has_launch_price_and_caps(): void
    {
        $this->seed(PlanSeeder::class);

        $enterprise = Plan::where('slug', 'enterprise')->first();

        $this->assertSame(44990, $enterprise->price_cents);
        $this->assertSame(14, $enterprise->trial_days);
        $this->assertSame(50000, $enterprise->features->max_customers);
        $this->assertSame(200, $enterprise->features->max_professionals);
        $this->assertSame(50, $enterprise->features->max_users);
        $this->assertSame(5000, $enterprise->features->max_services);
    }

    public function test_seeder_is_idempotent_on_populated_database(): void
    {
        $this->seed(PlanSeeder::class);
        $this->seed(PlanSeeder::class);

        $this->assertSame(3, Plan::count());

        $basic = Plan::where('slug', 'basic')->first();
        $this->assertSame(5990, $basic->price_cents);
        $this->assertSame(14, $basic->trial_days);
        $this->assertSame(100, $basic->features->max_customers);
    }

    public function test_seeder_does_not_overwrite_existing_plan_values(): void
    {
        Plan::create([
            'slug' => 'basic',
            'name' => 'Basic',
            'price_cents' => 1,
            'description' => 'Mutated',
            'trial_days' => 1,
            'features' => ['max_customers' => 1],
        ]);

        $this->seed(PlanSeeder::class);

        $basic = Plan::where('slug', 'basic')->first();

        $this->assertSame(1, $basic->price_cents);
        $this->assertSame(1, $basic->trial_days);
        $this->assertSame(1, $basic->features->max_customers);
    }

    public function test_seeder_throws_when_launch_plan_has_no_metadata(): void
    {
        $seeder = new PlanSeeder();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('PlanSeeder is missing metadata for plan slug [mystery]');

        $seeder->metadataFor('mystery');
    }

    public function test_seeder_metadata_helper_returns_named_plan_metadata(): void
    {
        $seeder = new PlanSeeder();

        $this->assertSame(
            [
                'name' => 'Basic',
                'description' => 'Plano básico para pequenos salões',
            ],
            $seeder->metadataFor('basic'),
        );

        $this->assertSame(
            [
                'name' => 'Pro',
                'description' => 'Plano profissional para salões em crescimento',
            ],
            $seeder->metadataFor('pro'),
        );
    }
}
