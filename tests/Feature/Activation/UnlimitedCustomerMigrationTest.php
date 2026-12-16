<?php

namespace Tests\Feature\Activation;

use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UnlimitedCustomerMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_15_180000_remove_customer_caps_from_plans.php');
    }

    public static function planVariants(): array
    {
        return [[true, false, 'basic'], [false, false, 'inactive'], [true, true, 'archived'], [true, false, 'custom']];
    }

    #[DataProvider('planVariants')]
    public function test_only_customer_cap_changes_for_every_plan(bool $active, bool $archived, string $slug): void
    {
        Http::preventStrayRequests();
        $plan = Plan::factory()->create(['slug' => $slug, 'is_active' => $active, 'archived_at' => $archived ? now() : null,
            'price_cents' => 12345, 'trial_days' => 19]);
        $features = ['max_customers' => 17, 'max_professionals' => 5, 'max_users' => 3, 'max_services' => 20, 'custom_flag' => ['keep' => true]];
        DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features)]);
        $before = (array) DB::table('plans')->find($plan->id);
        $subscription = Subscription::factory()->create(['organization_id' => $this->organization->id, 'plan_id' => $plan->id]);
        $subscriptionBefore = $subscription->refresh()->getRawOriginal();
        $this->migration()->up();
        $after = (array) DB::table('plans')->find($plan->id);
        $this->assertSame(array_diff_key($before, ['features' => true]), array_diff_key($after, ['features' => true]));
        $features['max_customers'] = null;
        $this->assertSame($features, json_decode($after['features'], true));
        $this->assertSame($subscriptionBefore, $subscription->fresh()->getRawOriginal());
        Http::assertNothingSent();
    }

    public function test_null_features_gain_only_unlimited_customer_key(): void
    {
        $plan = Plan::factory()->create(['features' => null]);
        $this->migration()->up();
        $this->assertSame(['max_customers' => null], json_decode(DB::table('plans')->find($plan->id)->features, true));
    }

    public function test_migration_is_idempotent(): void
    {
        Plan::factory()->create();
        $this->migration()->up();
        $before = DB::table('plans')->get()->toJson();
        $this->migration()->up();
        $this->assertSame($before, DB::table('plans')->get()->toJson());
    }

    public function test_reversal_does_not_invent_old_caps(): void
    {
        $plan = Plan::factory()->create();
        $this->migration()->up();
        $before = (array) DB::table('plans')->find($plan->id);
        $this->migration()->down();
        $this->assertSame($before, (array) DB::table('plans')->find($plan->id));
    }
}
