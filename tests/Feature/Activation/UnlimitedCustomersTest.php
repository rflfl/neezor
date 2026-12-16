<?php

namespace Tests\Feature\Activation;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\PlanEntitlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UnlimitedCustomersTest extends TestCase
{
    use RefreshDatabase;

    public static function portfolioSizes(): array
    {
        return [[100], [1000]];
    }

    #[DataProvider('portfolioSizes')]
    public function test_basic_can_add_next_customer_and_keeps_usage(int $size): void
    {
        $plan = Plan::factory()->create(['slug' => 'basic', 'features' => [
            'max_customers' => 100, 'max_professionals' => 5, 'max_users' => 3, 'max_services' => 20,
        ]]);
        Subscription::factory()->create(['organization_id' => $this->organization->id, 'plan_id' => $plan->id]);
        Customer::factory()->count($size)->create();
        $user = User::factory()->create();
        $rights = PlanEntitlement::for($this->organization);
        $this->assertNull($rights->cap('customers'));
        $this->assertNull($rights->remaining('customers'));
        $this->assertSame($size, $rights->usage('customers'));
        $this->assertSame($size, $rights->usageAll()['customers']);
        $this->assertSame(5, $rights->cap('professionals'));
        $this->assertSame(3, $rights->cap('users'));
        $this->assertSame(20, $rights->cap('services'));
        $this->actingAs($user)->postJson('/api/customers', ['name' => 'Next customer', 'phone' => '11999998888'])->assertCreated();
        $this->assertSame($size + 1, $rights->usage('customers'));
    }

    public function test_legacy_fallback_plan_is_unlimited(): void
    {
        Plan::factory()->create(['slug' => $this->organization->plan, 'features' => ['max_customers' => 0]]);
        $this->assertNull(PlanEntitlement::for($this->organization)->cap('customers'));
        $this->assertTrue(PlanEntitlement::for($this->organization)->canAdd('customers'));
    }
}
