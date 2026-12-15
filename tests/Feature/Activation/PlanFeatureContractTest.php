<?php

namespace Tests\Feature\Activation;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlanFeatureContractTest extends TestCase
{
    use RefreshDatabase;

    public static function acceptedFeatures(): array
    {
        return [[false, []], [false, ['max_customers' => null]], [true, []], [true, ['max_customers' => null]]];
    }

    #[DataProvider('acceptedFeatures')]
    public function test_admin_accepts_absent_or_null_customer_cap(bool $update, array $features): void
    {
        $actor = User::factory()->superAdmin()->create();
        $plan = $update ? Plan::factory()->create(['price_cents' => 5990, 'trial_days' => 14]) : null;
        $payload = ['slug' => 'contract-plan', 'name' => 'Contract plan', 'price_cents' => 5990,
            'trial_days' => 14, 'features' => $features + ['max_professionals' => 5, 'max_services' => 20]];
        $response = $update
            ? $this->actingAs($actor)->putJson('/api/admin/billing/plans/'.$plan->id, $payload)
            : $this->actingAs($actor)->postJson('/api/admin/billing/plans', $payload);
        $response->assertRedirect();
        $saved = Plan::where('slug', 'contract-plan')->firstOrFail();
        $this->assertNull($saved->features->max_customers);
        $this->assertSame(5, $saved->features->max_professionals);
        $this->assertSame(20, $saved->features->max_services);
        $this->assertSame(5990, $saved->price_cents);
        $this->assertSame(14, $saved->trial_days);
    }

    public static function rejectedFeatures(): array
    {
        return [[false, 0], [false, 100], [true, 0], [true, 1000]];
    }

    #[DataProvider('rejectedFeatures')]
    public function test_admin_cannot_reintroduce_finite_cap(bool $update, int $cap): void
    {
        $actor = User::factory()->superAdmin()->create();
        $plan = Plan::factory()->create();
        $before = $plan->refresh()->getRawOriginal();
        $payload = ['slug' => 'forbidden-cap', 'name' => 'Forbidden cap', 'price_cents' => 100,
            'features' => ['max_customers' => $cap]];
        $response = $update
            ? $this->actingAs($actor)->putJson('/api/admin/billing/plans/'.$plan->id, $payload)
            : $this->actingAs($actor)->postJson('/api/admin/billing/plans', $payload);
        $response->assertUnprocessable()->assertJsonValidationErrors('features.max_customers');
        $this->assertSame($before, $plan->fresh()->getRawOriginal());
        $this->assertDatabaseMissing('plans', ['slug' => 'forbidden-cap']);
    }

    public function test_internal_writes_normalize_finite_cap_and_keep_extra_features(): void
    {
        $plan = Plan::factory()->create(['features' => ['max_customers' => 100, 'extra' => 'keep', 'max_services' => 20]]);
        $this->assertSame(['max_customers' => null, 'extra' => 'keep', 'max_services' => 20], $plan->fresh()->features->getArrayCopy());
        $plan->features->max_customers = 1000;
        $plan->save();
        $this->assertNull($plan->fresh()->features->max_customers);
        $this->assertSame('keep', $plan->fresh()->features->extra);
    }

    public function test_serialization_normalizes_legacy_raw_features(): void
    {
        $plan = Plan::factory()->create();
        DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode(['max_customers' => 12, 'max_services' => 20, 'extra' => true])]);
        $this->assertSame(['max_customers' => null, 'max_services' => 20, 'extra' => true], $plan->fresh()->toArray()['features']);
        $this->assertSame(12, json_decode(DB::table('plans')->find($plan->id)->features, true)['max_customers']);
    }
}
