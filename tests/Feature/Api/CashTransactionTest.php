<?php

namespace Tests\Feature\Api;

use App\Http\Requests\StoreCashTransactionRequest;
use App\Http\Requests\UpdateCashTransactionRequest;
use App\Models\CashTransaction;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class CashTransactionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_lists_cash_transactions_for_authenticated_user()
    {
        CashTransaction::factory()->count(3)->create(['payment_method' => 'cash']);
        $otherOrg = Organization::factory()->create();
        CashTransaction::factory()->create(['organization_id' => $otherOrg->id, 'payment_method' => 'cash']);

        $response = $this->actingAs($this->user)
            ->getJson('/api/cash-transactions');

        $response->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/cash-transactions')->assertUnauthorized();
    }

    public function test_creates_an_income_transaction_with_zero_cash_registers_in_the_database()
    {
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('cash_registers'));

        $data = [
            'type' => 'income',
            'payment_method' => 'cash',
            'amount' => 150.00,
            'description' => 'Venda de produto',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-transactions', $data);

        $response->assertCreated()
            ->assertJsonFragment(['description' => 'Venda de produto']);

        $this->assertDatabaseHas('cash_transactions', [
            'description' => 'Venda de produto',
            'amount' => 150.00,
            'created_by' => $this->user->id,
        ]);
    }

    public function test_creates_an_expense_transaction()
    {
        $data = [
            'type' => 'expense',
            'payment_method' => 'cash',
            'amount' => 50.00,
            'description' => 'Compra de material',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-transactions', $data);

        $response->assertCreated();

        $this->assertDatabaseHas('cash_transactions', [
            'description' => 'Compra de material',
            'amount' => 50.00,
        ]);
    }

    public function test_creates_a_withdrawal_transaction()
    {
        $data = [
            'type' => 'withdrawal',
            'payment_method' => 'cash',
            'amount' => 100.00,
            'description' => 'Sangria',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-transactions', $data);

        $response->assertCreated();

        $this->assertDatabaseHas('cash_transactions', [
            'description' => 'Sangria',
            'amount' => 100.00,
        ]);
    }

    public function test_creates_a_supply_transaction()
    {
        $data = [
            'type' => 'supply',
            'payment_method' => 'cash',
            'amount' => 75.00,
            'description' => 'Suprimento',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-transactions', $data);

        $response->assertCreated();

        $this->assertDatabaseHas('cash_transactions', [
            'description' => 'Suprimento',
            'amount' => 75.00,
        ]);
    }

    public function test_requires_valid_type()
    {
        $data = [
            'type' => 'invalid',
            'amount' => 100.00,
            'description' => 'Teste',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-transactions', $data);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);
    }

    public function test_requires_positive_amount()
    {
        $data = [
            'type' => 'income',
            'amount' => 0,
            'description' => 'Teste',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-transactions', $data);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_shows_a_transaction()
    {
        $transaction = CashTransaction::factory()->create(['payment_method' => 'cash']);

        $response = $this->actingAs($this->user)
            ->getJson("/api/cash-transactions/{$transaction->id}");

        $response->assertOk()
            ->assertJsonFragment(['description' => $transaction->description]);
    }

    public function test_prevents_showing_other_users_transactions()
    {
        $otherOrg = Organization::factory()->create();
        $otherTransaction = CashTransaction::factory()->create(['organization_id' => $otherOrg->id, 'payment_method' => 'cash']);

        $this->actingAs($this->user)
            ->getJson("/api/cash-transactions/{$otherTransaction->id}")
            ->assertNotFound();
    }

    public function test_updates_a_transaction()
    {
        $transaction = CashTransaction::factory()->create([
            'type' => 'income',
            'payment_method' => 'cash',
            'amount' => 100.00,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-transactions/{$transaction->id}", [
                'type' => 'income',
                'amount' => 150.00,
                'description' => 'Updated',
            ]);

        $response->assertOk();

        $this->assertDatabaseHas('cash_transactions', [
            'id' => $transaction->id,
            'amount' => 150.00,
            'description' => 'Updated',
        ]);
    }

    public function test_deletes_a_transaction()
    {
        $transaction = CashTransaction::factory()->create([
            'type' => 'income',
            'payment_method' => 'cash',
            'amount' => 100.00,
        ]);

        $this->actingAs($this->user)
            ->deleteJson("/api/cash-transactions/{$transaction->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('cash_transactions', ['id' => $transaction->id]);
    }

    public function test_filters_by_type()
    {
        CashTransaction::factory()->create(['type' => 'income', 'payment_method' => 'cash']);
        CashTransaction::factory()->create(['type' => 'expense', 'payment_method' => 'cash']);

        $response = $this->actingAs($this->user)
            ->getJson('/api/cash-transactions?type=income');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    public function test_filters_by_date_range()
    {
        CashTransaction::factory()->create([
            'payment_method' => 'cash',
            'created_at' => now()->subDays(10),
        ]);
        CashTransaction::factory()->create([
            'payment_method' => 'cash',
            'created_at' => now(),
        ]);

        $start = now()->subDay()->format('Y-m-d');
        $end = now()->addDay()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/cash-transactions?start_date={$start}&end_date={$end}");

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    public function test_store_request_accepts_credit(): void
    {
        $request = new StoreCashTransactionRequest();
        $validator = Validator::make(
            ['type' => 'income', 'payment_method' => 'credit', 'amount' => 100, 'description' => 'test'],
            $request->rules(),
            $request->messages(),
        );

        $this->assertFalse($validator->fails());
    }

    public function test_store_request_accepts_debit(): void
    {
        $request = new StoreCashTransactionRequest();
        $validator = Validator::make(
            ['type' => 'income', 'payment_method' => 'debit', 'amount' => 100, 'description' => 'test'],
            $request->rules(),
            $request->messages(),
        );

        $this->assertFalse($validator->fails());
    }

    public function test_store_request_rejects_card(): void
    {
        $request = new StoreCashTransactionRequest();
        $validator = Validator::make(
            ['type' => 'income', 'payment_method' => 'card', 'amount' => 100, 'description' => 'test'],
            $request->rules(),
            $request->messages(),
        );

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('payment_method', $validator->errors()->toArray());
    }

    public function test_update_request_accepts_credit(): void
    {
        $request = new UpdateCashTransactionRequest();
        $validator = Validator::make(
            ['type' => 'income', 'payment_method' => 'credit', 'amount' => 100, 'description' => 'test'],
            $request->rules(),
            $request->messages(),
        );

        $this->assertFalse($validator->fails());
    }

    public function test_update_request_rejects_card(): void
    {
        $request = new UpdateCashTransactionRequest();
        $validator = Validator::make(
            ['type' => 'income', 'payment_method' => 'card', 'amount' => 100, 'description' => 'test'],
            $request->rules(),
            $request->messages(),
        );

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('payment_method', $validator->errors()->toArray());
    }
}
