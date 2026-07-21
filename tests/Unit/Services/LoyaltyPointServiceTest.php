<?php

namespace Tests\Unit\Services;

use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\LoyaltyPointTransaction;
use App\Models\User;
use App\Services\LoyaltyPointService;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LoyaltyPointServiceTest extends TestCase
{
    use RefreshDatabase;

    private LoyaltyPointService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LoyaltyPointService;
    }

    private function enableLoyalty(float $ratio = 1.0): void
    {
        $this->organization->update([
            'loyalty_enabled' => true,
            'loyalty_points_per_currency_unit' => $ratio,
        ]);
        TenantManager::setCurrentTenant($this->organization->fresh());
    }

    public function test_earn_credits_points_and_persists_on_entry(): void
    {
        $this->enableLoyalty(1.0);
        $customer = Customer::factory()->create();
        $entry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 100,
        ]);

        $this->service->earn($entry);

        $entry->refresh();
        $this->assertEquals(100, $entry->loyalty_points_earned);
        $this->assertEquals(100, $this->service->balanceFor($customer));
        $this->assertDatabaseHas('loyalty_point_transactions', [
            'customer_id' => $customer->id,
            'daily_service_entry_id' => $entry->id,
            'type' => 'earn',
            'points' => 100,
        ]);
    }

    public function test_earn_does_nothing_when_loyalty_disabled(): void
    {
        $customer = Customer::factory()->create();
        $entry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 100,
        ]);

        $this->service->earn($entry);

        $this->assertEquals(0, $this->service->balanceFor($customer));
        $this->assertDatabaseCount('loyalty_point_transactions', 0);
    }

    public function test_earn_floors_fractional_points_and_can_credit_zero(): void
    {
        $this->enableLoyalty(0.01);
        $customer = Customer::factory()->create();
        $entry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 10,
        ]);

        $this->service->earn($entry);

        $entry->refresh();
        $this->assertEquals(0, $entry->loyalty_points_earned);
        $this->assertDatabaseCount('loyalty_point_transactions', 0);
    }

    public function test_reverse_for_entry_reverses_earned_points(): void
    {
        $this->enableLoyalty(1.0);
        $customer = Customer::factory()->create();
        $entry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 100,
        ]);
        $this->service->earn($entry);

        $this->service->reverseForEntry($entry);

        $entry->refresh();
        $this->assertNull($entry->loyalty_points_earned);
        $this->assertEquals(0, $this->service->balanceFor($customer));
    }

    public function test_reverse_for_entry_refunds_redeemed_points(): void
    {
        $this->enableLoyalty(1.0);
        $customer = Customer::factory()->create();
        $earningEntry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 100,
        ]);
        $this->service->earn($earningEntry);

        $redeemingEntry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 50,
        ]);
        $this->service->redeem($redeemingEntry, 30);
        $this->assertEquals(70, $this->service->balanceFor($customer));

        $this->service->reverseForEntry($redeemingEntry);

        $redeemingEntry->refresh();
        $this->assertNull($redeemingEntry->loyalty_points_redeemed);
        $this->assertEquals(100, $this->service->balanceFor($customer));
    }

    public function test_reverse_for_entry_is_a_noop_when_nothing_to_reverse(): void
    {
        $this->enableLoyalty(1.0);
        $customer = Customer::factory()->create();
        $entry = DailyServiceEntry::factory()->pending()->create(['customer_id' => $customer->id]);

        $this->service->reverseForEntry($entry);

        $this->assertDatabaseCount('loyalty_point_transactions', 0);
    }

    public function test_adjust_earned_delta_credits_difference_when_amount_increases(): void
    {
        $this->enableLoyalty(1.0);
        $customer = Customer::factory()->create();
        $entry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 100,
        ]);
        $this->service->earn($entry);

        $entry->update(['gross_amount' => 150]);
        $this->service->adjustEarnedDelta($entry);

        $entry->refresh();
        $this->assertEquals(150, $entry->loyalty_points_earned);
        $this->assertEquals(150, $this->service->balanceFor($customer));
        $this->assertDatabaseHas('loyalty_point_transactions', [
            'daily_service_entry_id' => $entry->id,
            'type' => 'adjustment',
            'points' => 50,
        ]);
    }

    public function test_adjust_earned_delta_removes_difference_when_amount_decreases(): void
    {
        $this->enableLoyalty(1.0);
        $customer = Customer::factory()->create();
        $entry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 100,
        ]);
        $this->service->earn($entry);

        $entry->update(['gross_amount' => 40]);
        $this->service->adjustEarnedDelta($entry);

        $entry->refresh();
        $this->assertEquals(40, $entry->loyalty_points_earned);
        $this->assertEquals(40, $this->service->balanceFor($customer));
    }

    public function test_redeem_reduces_gross_amount_and_preserves_original_amount(): void
    {
        $this->enableLoyalty(1.0);
        $customer = Customer::factory()->create();
        $earningEntry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 100,
        ]);
        $this->service->earn($earningEntry);

        $entry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 150,
        ]);

        $this->service->redeem($entry, 50);

        $entry->refresh();
        $this->assertEquals(150, $entry->original_amount);
        $this->assertEquals(50, $entry->loyalty_discount_amount);
        $this->assertEquals(100, $entry->gross_amount);
        $this->assertEquals(50, $entry->loyalty_points_redeemed);
        $this->assertEquals(50, $this->service->balanceFor($customer));
    }

    public function test_redeem_rejects_more_points_than_balance(): void
    {
        $this->enableLoyalty(1.0);
        $customer = Customer::factory()->create();
        $entry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 150,
        ]);

        $this->expectException(ValidationException::class);
        $this->service->redeem($entry, 10);
    }

    public function test_redeem_rejects_discount_larger_than_entry_price(): void
    {
        $this->enableLoyalty(1.0);
        $customer = Customer::factory()->create();
        $earningEntry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 1000,
        ]);
        $this->service->earn($earningEntry);

        $entry = DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 50,
        ]);

        $this->expectException(ValidationException::class);
        $this->service->redeem($entry, 900);
    }

    public function test_adjust_credits_manual_points_with_reason(): void
    {
        $customer = Customer::factory()->create();
        $actor = User::factory()->create();

        $this->service->adjust($customer, 50, 'Bônus aniversário', $actor);

        $this->assertEquals(50, $this->service->balanceFor($customer));
        $this->assertDatabaseHas('loyalty_point_transactions', [
            'customer_id' => $customer->id,
            'actor_id' => $actor->id,
            'type' => 'adjustment',
            'points' => 50,
            'reason' => 'Bônus aniversário',
        ]);
    }

    public function test_adjust_rejects_negative_resulting_balance(): void
    {
        $customer = Customer::factory()->create();
        $actor = User::factory()->create();
        $this->service->adjust($customer, 20, 'Saldo inicial', $actor);

        $this->expectException(ValidationException::class);
        $this->service->adjust($customer, -30, 'Correção', $actor);
    }

    public function test_adjust_rejects_empty_reason(): void
    {
        $customer = Customer::factory()->create();
        $actor = User::factory()->create();

        $this->expectException(ValidationException::class);
        $this->service->adjust($customer, 10, '', $actor);
    }

    public function test_adjust_rejects_zero_points(): void
    {
        $customer = Customer::factory()->create();
        $actor = User::factory()->create();

        $this->expectException(ValidationException::class);
        $this->service->adjust($customer, 0, 'Motivo qualquer', $actor);
    }

    public function test_balance_for_returns_zero_when_no_ledger_rows(): void
    {
        $customer = Customer::factory()->create();

        $this->assertEquals(0, $this->service->balanceFor($customer));
    }
}
