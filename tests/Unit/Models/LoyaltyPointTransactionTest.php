<?php

namespace Tests\Unit\Models;

use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\LoyaltyPointTransaction;
use App\Models\Organization;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoyaltyPointTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_creates_transaction_with_sensible_defaults()
    {
        $transaction = LoyaltyPointTransaction::factory()->create();

        $this->assertSame('earn', $transaction->type);
        $this->assertIsInt($transaction->points);
        $this->assertGreaterThan(0, $transaction->points);
        $this->assertNull($transaction->reason);
    }

    public function test_customer_relation_returns_the_right_customer()
    {
        $customer = Customer::factory()->create();
        $transaction = LoyaltyPointTransaction::factory()->create([
            'customer_id' => $customer->id,
        ]);

        $this->assertInstanceOf(Customer::class, $transaction->customer);
        $this->assertTrue($transaction->customer->is($customer));
    }

    public function test_daily_service_entry_relation_returns_the_right_entry_when_set()
    {
        $entry = DailyServiceEntry::factory()->create();
        $transaction = LoyaltyPointTransaction::factory()->create([
            'daily_service_entry_id' => $entry->id,
        ]);

        $this->assertInstanceOf(DailyServiceEntry::class, $transaction->dailyServiceEntry);
        $this->assertTrue($transaction->dailyServiceEntry->is($entry));
    }

    public function test_daily_service_entry_relation_is_null_when_unset()
    {
        $transaction = LoyaltyPointTransaction::factory()->create([
            'daily_service_entry_id' => null,
        ]);

        $this->assertNull($transaction->dailyServiceEntry);
    }

    public function test_actor_relation_returns_the_right_user_when_set()
    {
        $actor = User::factory()->create();
        $transaction = LoyaltyPointTransaction::factory()->create([
            'actor_id' => $actor->id,
        ]);

        $this->assertInstanceOf(User::class, $transaction->actor);
        $this->assertTrue($transaction->actor->is($actor));
    }

    public function test_transaction_created_under_one_tenant_is_not_visible_under_another()
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();

        TenantManager::setCurrentTenant($orgA);
        $transaction = LoyaltyPointTransaction::factory()->create();

        TenantManager::setCurrentTenant($orgB);

        $this->assertNull(LoyaltyPointTransaction::find($transaction->id));
    }
}
