<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\User;
use App\Services\LoyaltyPointService;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoyaltyAdjustmentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_credit_points_with_a_reason(): void
    {
        $customer = Customer::factory()->create();

        $response = $this->actingAs($this->user())->postJson(
            "/api/customers/{$customer->id}/loyalty-adjustments",
            ['points' => 50, 'reason' => 'Bônus aniversário']
        );

        $response->assertCreated()->assertJsonFragment(['balance' => 50]);
        $this->assertDatabaseHas('loyalty_point_transactions', [
            'customer_id' => $customer->id,
            'type' => 'adjustment',
            'points' => 50,
            'reason' => 'Bônus aniversário',
        ]);
    }

    public function test_non_admin_attendant_gets_403(): void
    {
        $organization = TenantManager::getCurrentTenant();
        $attendant = User::factory()->create();
        $organization->users()->updateExistingPivot($attendant->id, ['role' => 'attendant']);
        $customer = Customer::factory()->create();

        $response = $this->actingAs($attendant)->postJson(
            "/api/customers/{$customer->id}/loyalty-adjustments",
            ['points' => 50, 'reason' => 'Bônus aniversário']
        );

        $response->assertForbidden();
    }

    public function test_missing_reason_returns_422(): void
    {
        $customer = Customer::factory()->create();

        $response = $this->actingAs($this->user())->postJson(
            "/api/customers/{$customer->id}/loyalty-adjustments",
            ['points' => 50, 'reason' => '']
        );

        $response->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    }

    public function test_adjustment_that_would_go_negative_returns_422(): void
    {
        $customer = Customer::factory()->create();
        app(LoyaltyPointService::class)->adjust($customer, 20, 'Saldo inicial', $this->user());

        $response = $this->actingAs($this->user())->postJson(
            "/api/customers/{$customer->id}/loyalty-adjustments",
            ['points' => -30, 'reason' => 'Correção']
        );

        $response->assertUnprocessable();
    }

    private function user(): User
    {
        return User::factory()->create();
    }
}
