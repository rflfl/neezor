<?php

namespace Tests\Feature\Api;

use App\Models\CashRegister;
use App\Models\Organization;
use App\Models\User;
use App\Services\CashRegisterStatus;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashRegisterApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    // test
    public function test_lists_cash_registers()
    {
        CashRegister::factory()->count(3)->create(['opened_by' => $this->user->id]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/cash-registers');

        $response->assertOk()
            ->assertJsonCount(3, 'data');
    }

    // test
    public function test_opens_a_cash_register()
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-registers', [
                'opening_amount' => 150.00,
            ]);

        $response->assertCreated()
            ->assertJsonFragment([
                'opening_amount' => '150.00',
                'status' => 'open',
            ]);

        $this->assertDatabaseHas('cash_registers', [
            'opened_by' => $this->user->id,
            'opening_amount' => 150.00,
            'status' => 'open',
        ]);
    }

    // test
    public function test_prevents_opening_when_already_open()
    {
        CashRegister::factory()->openToday()->create([
            'opened_by' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-registers', [
                'opening_amount' => 100.00,
            ]);

        $response->assertUnprocessable()
            ->assertJsonFragment(['message' => 'Já existe um caixa aberto'])
            ->assertJsonStructure(['cash_register_state']);
    }

    // test
    public function test_prevents_opening_when_stale_register_exists()
    {
        $register = CashRegister::factory()->openYesterday()->create([
            'opened_by' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/cash-registers', [
                'opening_amount' => 100.00,
            ]);

        $response->assertUnprocessable()
            ->assertJsonFragment([
                'message' => 'Não é possível abrir um novo caixa. Feche o caixa em aberto de '
                    . \Carbon\Carbon::parse($register->open_date)->format('d/m/Y') . ' primeiro.',
            ])
            ->assertJsonStructure(['cash_register_state']);
    }

    // test
    public function test_closes_a_cash_register()
    {
        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => 'open',
            'expected_amount' => 500.00,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}", [
                'closing_amount' => 495.00,
                'closing_note' => 'Diferença de troco',
            ]);

        $response->assertOk()
            ->assertJsonFragment([
                'status' => 'closed',
                'counted_amount' => '495.00',
                'difference_amount' => '-5.00',
                'closing_note' => 'Diferença de troco',
            ]);
    }

    // test
    public function test_calculates_positive_difference_on_close()
    {
        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => 'open',
            'expected_amount' => 500.00,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}", [
                'closing_amount' => 510.00,
            ]);

        $response->assertOk()
            ->assertJsonFragment([
                'difference_amount' => '10.00',
            ]);
    }

    // test
    public function test_prevents_closing_already_closed_cash_register()
    {
        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => 'closed',
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}", [
                'closing_amount' => 100.00,
            ]);

        $response->assertUnprocessable()
            ->assertJsonFragment(['message' => 'Caixa já está fechado']);
    }

    // test
    public function test_close_fires_cash_register_closed_event()
    {
        \Illuminate\Support\Facades\Event::fake();

        $cashRegister = CashRegister::factory()->create([
            'organization_id' => $this->organization->id,
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'expected_amount' => 500.00,
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}", [
                'closing_amount' => 495.00,
            ])->assertOk();

        \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\CashRegisterClosed::class);
    }

    // test
    public function test_prevents_race_condition_double_close()
    {
        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'expected_amount' => 500.00,
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}", [
                'closing_amount' => 495.00,
            ])->assertOk();

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}", [
                'closing_amount' => 100.00,
            ]);

        $response->assertUnprocessable()
            ->assertJsonFragment(['message' => 'Caixa já está fechado']);
    }

    // test
    public function test_returns_open_cash_register()
    {
        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->toDateString(),
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/cash-registers/open');

        $response->assertOk()
            ->assertJson([
                'state' => CashRegisterStatus::STATE_OPEN,
                'register' => ['id' => $cashRegister->id],
            ]);
    }

    // test
    public function test_returns_null_when_no_open_cash_register()
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/cash-registers/open');

        $response->assertOk()
            ->assertExactJson(['state' => CashRegisterStatus::STATE_CLOSED]);
    }

    // test
    public function test_deletes_a_cash_register()
    {
        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_CLOSED,
        ]);

        $this->actingAs($this->user)
            ->deleteJson("/api/cash-registers/{$cashRegister->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('cash_registers', ['id' => $cashRegister->id]);
    }

    // test
    public function test_open_endpoint_returns_state_open_for_today()
    {
        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->toDateString(),
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/cash-registers/open');

        $response->assertOk()
            ->assertJson([
                'state' => CashRegisterStatus::STATE_OPEN,
                'register' => ['id' => $cashRegister->id],
            ]);
    }

    // test
    public function test_open_endpoint_returns_state_stale_when_previous_day_register_open()
    {
        CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/cash-registers/open');

        $response->assertOk()
            ->assertJson([
                'state' => CashRegisterStatus::STATE_STALE,
            ])
            ->assertJsonStructure([
                'state',
                'register' => ['id'],
            ]);
    }

    // test
    public function test_close_stale_endpoint_succeeds_for_admin()
    {
        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
            'expected_amount' => 500.00,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}/close-stale", [
                'reason' => 'Esqueci de fechar ontem',
            ]);

        $response->assertOk()
            ->assertJson([
                'status' => CashRegister::STATE_CLOSED,
                'closing_note' => 'Esqueci de fechar ontem',
                'closed_by' => $this->user->id,
            ]);

        $this->assertDatabaseHas('cash_registers', [
            'id' => $cashRegister->id,
            'status' => CashRegister::STATE_CLOSED,
            'closing_note' => 'Esqueci de fechar ontem',
            'closed_by' => $this->user->id,
        ]);
    }

    // test
    public function test_close_stale_endpoint_returns_403_for_attendant()
    {
        $attendant = User::factory()->create();
        $attendant->organizations()->updateExistingPivot($this->organization->id, ['role' => 'attendant']);

        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
        ]);

        $response = $this->actingAs($attendant)
            ->putJson("/api/cash-registers/{$cashRegister->id}/close-stale", [
                'reason' => 'Esqueci de fechar ontem',
            ]);

        $response->assertForbidden();
    }

    // test
    public function test_close_stale_endpoint_returns_422_for_short_reason()
    {
        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}/close-stale", [
                'reason' => 'x',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);
    }

    // test
    public function test_close_stale_endpoint_returns_422_for_non_stale_register()
    {
        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->toDateString(),
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}/close-stale", [
                'reason' => 'Tentando fechar caixa de hoje',
            ]);

        $response->assertUnprocessable()
            ->assertJsonFragment(['message' => 'O caixa não está em estado de fechamento forçado']);
    }

    // test
    public function test_close_stale_endpoint_does_not_leak_across_tenants()
    {
        $otherOrg = Organization::factory()->create();
        $otherRegister = CashRegister::factory()->create([
            'organization_id' => $otherOrg->id,
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$otherRegister->id}/close-stale", [
                'reason' => 'Nao deveria ver este caixa',
            ]);

        $response->assertNotFound();
    }

    // test
    public function test_close_stale_fires_cash_register_closed_event()
    {
        \Illuminate\Support\Facades\Event::fake();

        $cashRegister = CashRegister::factory()->create([
            'organization_id' => $this->organization->id,
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
            'expected_amount' => 500.00,
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}/close-stale", [
                'reason' => 'Esqueci de fechar ontem',
            ])->assertOk();

        \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\CashRegisterClosed::class);
    }

    // test
    public function test_close_stale_endpoint_returns_422_when_register_already_closed()
    {
        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
            'expected_amount' => 500.00,
        ]);

        $cashRegister->update([
            'status' => CashRegister::STATE_CLOSED,
            'closed_by' => $this->user->id,
            'closing_note' => 'Fechado por outro admin',
            'counted_amount' => 500.00,
            'difference_amount' => 0,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}/close-stale", [
                'reason' => 'Tentando fechar caixa ja fechado',
            ]);

        $response->assertUnprocessable()
            ->assertJsonFragment(['message' => 'O caixa não está em estado de fechamento forçado']);
    }

    // test
    public function test_close_stale_logs_audit_line()
    {
        $logger = \Mockery::mock();
        $logger->shouldReceive('info')
            ->once()
            ->with('cash_register.force_close', \Mockery::on(function ($context) {
                return isset($context['register_id'])
                    && isset($context['actor_id'])
                    && isset($context['reason'])
                    && isset($context['open_date'])
                    && isset($context['expected_amount'])
                    && isset($context['organization_id']);
            }));

        \Illuminate\Support\Facades\Log::shouldReceive('channel')
            ->with('security')
            ->once()
            ->andReturn($logger);

        $cashRegister = CashRegister::factory()->create([
            'organization_id' => $this->organization->id,
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
            'expected_amount' => 500.00,
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}/close-stale", [
                'reason' => 'Esqueci de fechar ontem',
            ])->assertOk();
    }

    // test
    public function test_stale_endpoint_returns_stale_registers_for_admin()
    {
        CashRegister::factory()->count(2)->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/cash-registers/stale');

        $response->assertOk();
        $this->assertCount(2, $response->json());
    }

    // test
    public function test_stale_endpoint_returns_403_for_attendant()
    {
        $attendant = User::factory()->create();
        $attendant->organizations()->updateExistingPivot($this->organization->id, ['role' => 'attendant']);

        $response = $this->actingAs($attendant)
            ->getJson('/api/cash-registers/stale');

        $response->assertForbidden();
    }

    // test
    public function test_stale_endpoint_returns_empty_array_for_admin_with_no_stale_registers()
    {
        CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->toDateString(),
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/cash-registers/stale');

        $response->assertOk();
        $this->assertCount(0, $response->json());
    }
}
