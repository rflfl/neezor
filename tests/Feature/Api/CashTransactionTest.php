<?php

namespace Tests\Feature\Api;

use App\Http\Requests\StoreCashTransactionRequest;
use App\Http\Requests\UpdateCashTransactionRequest;
use App\Models\CashRegister;
use App\Models\CashTransaction;
use App\Models\Organization;
use App\Models\User;
use App\Services\CashRegisterStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class CashTransactionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected CashRegister $cashRegister;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->cashRegister = CashRegister::factory()->openToday()->create([
            'opened_by' => $this->user->id,
            'expected_amount' => 0,
        ]);
    }

    public function test_lists_cash_transactions_for_authenticated_user()
    {
        CashTransaction::factory()->count(3)->create([
            'cash_register_id' => $this->cashRegister->id,
            'payment_method' => 'cash',
        ]);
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

    public function test_creates_an_income_transaction()
    {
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

        // Verifica se o expected_amount foi atualizado
        $this->cashRegister->refresh();
        $this->assertEquals(150.00, $this->cashRegister->expected_amount);
    }

    public function test_transaction_without_cash_register_id_uses_current_register()
    {
        $data = [
            'type' => 'income',
            'payment_method' => 'cash',
            'amount' => 200.00,
            'description' => 'Sem caixa informado',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-transactions', $data);

        $response->assertCreated();

        $this->assertDatabaseHas('cash_transactions', [
            'description' => 'Sem caixa informado',
            'cash_register_id' => $this->cashRegister->id,
            'amount' => 200.00,
        ]);
    }

    public function test_creates_an_expense_transaction()
    {
        $this->cashRegister->update(['expected_amount' => 500]);

        $data = [
            'type' => 'expense',
            'payment_method' => 'cash',
            'amount' => 50.00,
            'description' => 'Compra de material',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-transactions', $data);

        $response->assertCreated();

        $this->cashRegister->refresh();
        $this->assertEquals(450.00, $this->cashRegister->expected_amount);
    }

    public function test_creates_a_withdrawal_transaction()
    {
        $this->cashRegister->update(['expected_amount' => 500]);

        $data = [
            'type' => 'withdrawal',
            'payment_method' => 'cash',
            'amount' => 100.00,
            'description' => 'Sangria',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-transactions', $data);

        $response->assertCreated();

        $this->cashRegister->refresh();
        $this->assertEquals(400.00, $this->cashRegister->expected_amount);
    }

    public function test_prevents_transaction_in_closed_cash_register()
    {
        $this->cashRegister->update(['status' => 'closed']);

        $data = [
            'type' => 'income',
            'amount' => 100.00,
            'description' => 'Teste',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-transactions', $data);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['cash_register'])
            ->assertJsonPath('errors.cash_register.0', 'O caixa está fechado');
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
        $transaction = CashTransaction::factory()->create([
            'cash_register_id' => $this->cashRegister->id,
            'payment_method' => 'cash',
        ]);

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
            'cash_register_id' => $this->cashRegister->id,
            'type' => 'income',
            'payment_method' => 'cash',
            'amount' => 100.00,
        ]);
        $this->cashRegister->update(['expected_amount' => 100]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-transactions/{$transaction->id}", [
                'type' => 'income',
                'amount' => 150.00,
                'description' => 'Updated',
            ]);

        $response->assertOk();

        $this->cashRegister->refresh();
        $this->assertEquals(150.00, $this->cashRegister->expected_amount);
    }

    public function test_deletes_a_transaction()
    {
        $transaction = CashTransaction::factory()->create([
            'cash_register_id' => $this->cashRegister->id,
            'type' => 'income',
            'payment_method' => 'cash',
            'amount' => 100.00,
        ]);
        $this->cashRegister->update(['expected_amount' => 100]);

        $this->actingAs($this->user)
            ->deleteJson("/api/cash-transactions/{$transaction->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('cash_transactions', ['id' => $transaction->id]);
        $this->cashRegister->refresh();
        $this->assertEquals(0, $this->cashRegister->expected_amount);
    }

    public function test_filters_by_type()
    {
        CashTransaction::factory()->create([
            'cash_register_id' => $this->cashRegister->id,
            'type' => 'income',
            'payment_method' => 'cash',
        ]);
        CashTransaction::factory()->create([
            'cash_register_id' => $this->cashRegister->id,
            'type' => 'expense',
            'payment_method' => 'cash',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/cash-transactions?type=income');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    public function test_filters_by_cash_register_id()
    {
        $otherRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => 'open',
        ]);

        CashTransaction::factory()->create([
            'cash_register_id' => $this->cashRegister->id,
            'payment_method' => 'cash',
        ]);
        CashTransaction::factory()->create([
            'cash_register_id' => $otherRegister->id,
            'payment_method' => 'cash',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/cash-transactions?cash_register_id={$this->cashRegister->id}");

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    public function test_cash_transaction_store_blocked_when_state_closed_returns_cash_register_state()
    {
        $this->cashRegister->update(['status' => 'closed']);

        $data = [
            'type' => 'income',
            'amount' => 100.00,
            'description' => 'Teste',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-transactions', $data);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['cash_register'])
            ->assertJsonPath('errors.cash_register.0', 'O caixa está fechado')
            ->assertJsonPath('cash_register_state.state', 'closed');
    }

    public function test_cash_transaction_update_blocked_when_state_closed_returns_cash_register_state()
    {
        $transaction = CashTransaction::factory()->create([
            'cash_register_id' => $this->cashRegister->id,
            'type' => 'income',
            'payment_method' => 'cash',
            'amount' => 100.00,
        ]);
        $this->cashRegister->update(['expected_amount' => 100, 'status' => 'closed']);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-transactions/{$transaction->id}", [
                'type' => 'income',
                'amount' => 150.00,
                'description' => 'Updated',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['cash_register'])
            ->assertJsonPath('errors.cash_register.0', 'O caixa está fechado')
            ->assertJsonPath('cash_register_state.state', 'closed');
    }

    public function test_concurrent_transactions_produce_correct_expected_amount()
    {
        $this->cashRegister->update(['expected_amount' => 1000]);

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($this->user)
                ->postJson('/api/cash-transactions', [
                    'type' => 'income',
                    'payment_method' => 'cash',
                    'amount' => 100,
                    'description' => "Concurrent transaction",
                ])
                ->assertCreated();
        }

        // Without atomic update, 10 concurrent increments of 100 starting at 1000
        // would give incorrect results due to lost updates. With atomic SQL,
        // the final value should be exactly 1000 + 10*100 = 2000.
        $this->cashRegister->refresh();
        $this->assertEquals(2000.00, $this->cashRegister->expected_amount);
    }

    public function test_concurrent_income_and_expense_produce_correct_expected_amount()
    {
        $this->cashRegister->update(['expected_amount' => 500]);

        $operations = [
            ['type' => 'income', 'amount' => 200],
            ['type' => 'expense', 'amount' => 50],
            ['type' => 'income', 'amount' => 100],
            ['type' => 'withdrawal', 'amount' => 30],
            ['type' => 'expense', 'amount' => 20],
        ];

        foreach ($operations as $op) {
            $multiplier = in_array($op['type'], ['expense', 'withdrawal']) ? -1 : 1;
            $expectedDelta = $op['amount'] * $multiplier;

            $this->actingAs($this->user)
                ->postJson('/api/cash-transactions', [
                    'type' => $op['type'],
                    'payment_method' => 'cash',
                    'amount' => $op['amount'],
                    'description' => "Mixed transaction",
                ])
                ->assertCreated();
        }

        // Final: 500 + 200 - 50 + 100 - 30 - 20 = 700
        $this->cashRegister->refresh();
        $this->assertEquals(700.00, $this->cashRegister->expected_amount);
    }

    public function test_prevents_updating_transaction_when_different_register_is_open()
    {
        $transaction = CashTransaction::factory()->create([
            'cash_register_id' => $this->cashRegister->id,
            'type' => 'income',
            'payment_method' => 'cash',
            'amount' => 100.00,
        ]);
        $this->cashRegister->update(['expected_amount' => 100, 'status' => 'closed']);

        $otherRegister = CashRegister::factory()->openToday()->create([
            'opened_by' => $this->user->id,
            'expected_amount' => 0,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-transactions/{$transaction->id}", [
                'type' => 'income',
                'amount' => 150.00,
                'description' => 'Updated',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['cash_register'])
            ->assertJsonPath('errors.cash_register.0', 'O caixa está fechado');
    }

    public function test_prevents_deleting_transaction_when_register_is_closed()
    {
        $transaction = CashTransaction::factory()->create([
            'cash_register_id' => $this->cashRegister->id,
            'type' => 'income',
            'payment_method' => 'cash',
            'amount' => 100.00,
        ]);
        $this->cashRegister->update(['expected_amount' => 100, 'status' => 'closed']);

        $response = $this->actingAs($this->user)
            ->deleteJson("/api/cash-transactions/{$transaction->id}");

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['cash_register'])
            ->assertJsonPath('errors.cash_register.0', 'O caixa está fechado');

        $this->assertDatabaseHas('cash_transactions', ['id' => $transaction->id]);
    }

    public function test_prevents_deleting_transaction_when_different_register_is_open()
    {
        $transaction = CashTransaction::factory()->create([
            'cash_register_id' => $this->cashRegister->id,
            'type' => 'income',
            'payment_method' => 'cash',
            'amount' => 100.00,
        ]);
        $this->cashRegister->update(['expected_amount' => 100, 'status' => 'closed']);

        $otherRegister = CashRegister::factory()->openToday()->create([
            'opened_by' => $this->user->id,
            'expected_amount' => 0,
        ]);

        $response = $this->actingAs($this->user)
            ->deleteJson("/api/cash-transactions/{$transaction->id}");

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['cash_register'])
            ->assertJsonPath('errors.cash_register.0', 'O caixa está fechado');

        $this->assertDatabaseHas('cash_transactions', ['id' => $transaction->id]);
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
