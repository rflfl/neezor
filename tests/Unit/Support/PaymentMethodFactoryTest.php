<?php

namespace Tests\Unit\Support;

use App\Models\CashRegister;
use App\Models\CashTransaction;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Support\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentMethodFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_service_entry_factory_produces_all_payment_methods(): void
    {
        $customer = Customer::factory()->create();
        $professional = Professional::factory()->create();
        $service = Service::factory()->create();

        $entries = DailyServiceEntry::factory()
            ->count(200)
            ->make([
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
            ]);

        $methods = $entries
            ->whereNotNull('payment_method')
            ->pluck('payment_method')
            ->unique()
            ->values()
            ->toArray();

        foreach (PaymentMethod::ALL as $method) {
            $this->assertContains($method, $methods, "Factory did not produce payment_method '{$method}'");
        }
    }

    public function test_cash_transaction_factory_produces_all_payment_methods(): void
    {
        $cashRegister = CashRegister::factory()->openToday()->create([
            'opened_by' => User::factory()->create()->id,
            'expected_amount' => 0,
        ]);
        $user = User::factory()->create();

        $transactions = CashTransaction::factory()
            ->count(200)
            ->make([
                'cash_register_id' => $cashRegister->id,
                'created_by' => $user->id,
            ]);

        $methods = $transactions
            ->pluck('payment_method')
            ->unique()
            ->values()
            ->toArray();

        foreach (PaymentMethod::ALL as $method) {
            $this->assertContains($method, $methods, "Factory did not produce payment_method '{$method}'");
        }
    }

    public function test_daily_service_entry_paid_state_uses_valid_payment_method(): void
    {
        $entry = DailyServiceEntry::factory()->paid()->create();

        $this->assertNotNull($entry->payment_method);
        $this->assertTrue(
            PaymentMethod::isValid($entry->payment_method),
            sprintf('Expected payment_method to be in PaymentMethod::ALL, got "%s"', $entry->payment_method)
        );
    }

    public function test_daily_service_entry_pending_state_has_null_payment_method(): void
    {
        $entry = DailyServiceEntry::factory()->pending()->create();

        $this->assertNull($entry->payment_method);
    }
}
