<?php

namespace Tests\Feature\Api;

use App\Models\CashReconciliation;
use App\Models\CashTransaction;
use App\Models\DailyServiceEntry;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/cash-reconciliations')->assertUnauthorized();
        $this->postJson('/api/cash-reconciliations', [])->assertUnauthorized();
    }

    public function test_lists_reconciliations_for_authenticated_user_scoped_to_organization()
    {
        CashReconciliation::factory()->count(2)->create();

        $otherOrg = Organization::factory()->create();
        CashReconciliation::factory()->create(['organization_id' => $otherOrg->id]);

        $response = $this->actingAs($this->user)->getJson('/api/cash-reconciliations');

        $response->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_creates_a_reconciliation_with_calculated_expected_amount()
    {
        $today = now()->toDateString();

        DailyServiceEntry::factory()->create([
            'service_date' => $today,
            'gross_amount' => 100,
            'payment_status' => 'paid',
        ]);

        // created_at is auto-managed by Eloquent (not mass-assignable), so this transaction is
        // naturally timestamped "now" — falls inside the [yesterday, tomorrow] window below.
        CashTransaction::factory()->create([
            'type' => 'supply',
            'amount' => 20,
        ]);

        $response = $this->actingAs($this->user)->postJson('/api/cash-reconciliations', [
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'counted_amount' => 115,
            'note' => 'Conferência do período',
        ]);

        $response->assertCreated()
            ->assertJsonPath('expected_amount', '120.00')
            ->assertJsonPath('counted_amount', '115.00')
            ->assertJsonPath('difference_amount', '-5.00')
            ->assertJsonPath('note', 'Conferência do período')
            ->assertJsonPath('creator.id', $this->user->id);

        $this->assertDatabaseCount('cash_reconciliations', 1);
    }

    public function test_expected_amount_is_zero_when_no_transactions_in_period()
    {
        $response = $this->actingAs($this->user)->postJson('/api/cash-reconciliations', [
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
            'counted_amount' => 50,
        ]);

        $response->assertCreated()
            ->assertJsonPath('expected_amount', '0.00')
            ->assertJsonPath('difference_amount', '50.00');
    }

    public function test_requires_start_and_end_date()
    {
        $response = $this->actingAs($this->user)->postJson('/api/cash-reconciliations', [
            'counted_amount' => 50,
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['start_date', 'end_date']);
    }

    public function test_requires_end_date_on_or_after_start_date()
    {
        $response = $this->actingAs($this->user)->postJson('/api/cash-reconciliations', [
            'start_date' => '2026-07-10',
            'end_date' => '2026-07-01',
            'counted_amount' => 50,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['end_date']);
    }

    public function test_requires_non_negative_numeric_counted_amount()
    {
        $response = $this->actingAs($this->user)->postJson('/api/cash-reconciliations', [
            'start_date' => '2026-07-01',
            'end_date' => '2026-07-31',
            'counted_amount' => -10,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['counted_amount']);
    }

    public function test_allows_multiple_reconciliations_for_the_same_period()
    {
        $payload = [
            'start_date' => '2026-07-01',
            'end_date' => '2026-07-31',
            'counted_amount' => 50,
        ];

        $this->actingAs($this->user)->postJson('/api/cash-reconciliations', $payload)->assertCreated();
        $this->actingAs($this->user)->postJson('/api/cash-reconciliations', $payload)->assertCreated();

        $this->assertDatabaseCount('cash_reconciliations', 2);
    }

    public function test_reconciliation_has_no_update_or_delete_route()
    {
        $reconciliation = CashReconciliation::factory()->create();

        $this->actingAs($this->user)
            ->putJson("/api/cash-reconciliations/{$reconciliation->id}", ['counted_amount' => 1])
            ->assertNotFound();

        $this->actingAs($this->user)
            ->deleteJson("/api/cash-reconciliations/{$reconciliation->id}")
            ->assertNotFound();
    }

    public function test_creating_a_reconciliation_does_not_block_subsequent_cash_writes()
    {
        $this->actingAs($this->user)->postJson('/api/cash-reconciliations', [
            'start_date' => '2026-07-01',
            'end_date' => '2026-07-31',
            'counted_amount' => 50,
        ])->assertCreated();

        $this->actingAs($this->user)->postJson('/api/cash-transactions', [
            'type' => 'income',
            'payment_method' => 'cash',
            'amount' => 30,
            'description' => 'Venda avulsa',
        ])->assertCreated();
    }
}
