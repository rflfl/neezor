<?php

namespace Tests\Feature\Api;

use App\Events\CashRegisterClosed;
use App\Models\CashRegister;
use App\Models\User;
use App\Services\CashRegisterStatus;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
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
                    .Carbon::parse($register->open_date)->format('d/m/Y').' primeiro.',
            ])
            ->assertJsonStructure(['cash_register_state']);
    }

    // test
    public function test_closes_a_cash_register()
    {
        $logger = \Mockery::mock();
        $logger->shouldReceive('info')
            ->once()
            ->with('cash_register.closed', \Mockery::any());
        \Illuminate\Support\Facades\Log::shouldReceive('channel')
            ->with('security')
            ->once()
            ->andReturn($logger);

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
        $cashRegister = CashRegister::factory()->openToday()->create([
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
        $cashRegister = CashRegister::factory()->openToday()->create([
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
        Event::fake();

        $cashRegister = CashRegister::factory()->openToday()->create([
            'organization_id' => $this->organization->id,
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'expected_amount' => 500.00,
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}", [
                'closing_amount' => 495.00,
            ])->assertOk();

        Event::assertDispatched(CashRegisterClosed::class);
    }

    // test
    public function test_prevents_race_condition_double_close()
    {
        $cashRegister = CashRegister::factory()->openToday()->create([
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
    public function test_unified_close_audit_log_shape_on_stale_close()
    {
        $logger = \Mockery::mock();
        $logger->shouldReceive('info')
            ->once()
            ->with('cash_register.closed', \Mockery::on(function ($context) {
                return isset($context['register_id'])
                    && isset($context['actor_id'])
                    && $context['force_close'] === true
                    && isset($context['counted_amount'])
                    && isset($context['expected_amount'])
                    && isset($context['difference_amount'])
                    && isset($context['closing_note'])
                    && isset($context['open_date'])
                    && isset($context['organization_id']);
            }));
        \Illuminate\Support\Facades\Log::shouldReceive('channel')
            ->with('security')
            ->once()
            ->andReturn($logger);

        $cashRegister = CashRegister::factory()->openYesterday()->create([
            'organization_id' => $this->organization->id,
            'opened_by' => $this->user->id,
            'expected_amount' => 500.00,
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}", [
                'closing_amount' => 495.00,
                'closing_note' => 'Fechamento de caixa antigo com justificativa',
            ])->assertOk();
    }

    // test
    public function test_unified_close_audit_log_shape_on_current_day_close()
    {
        $logger = \Mockery::mock();
        $logger->shouldReceive('info')
            ->once()
            ->with('cash_register.closed', \Mockery::on(function ($context) {
                return $context['force_close'] === false
                    && $context['closing_note'] === null;
            }));
        \Illuminate\Support\Facades\Log::shouldReceive('channel')
            ->with('security')
            ->once()
            ->andReturn($logger);

        $cashRegister = CashRegister::factory()->openToday()->create([
            'organization_id' => $this->organization->id,
            'opened_by' => $this->user->id,
            'expected_amount' => 500.00,
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}", [
                'closing_amount' => 500.00,
            ])->assertOk();
    }

    // test
    public function test_unified_close_audit_log_not_emitted_on_validation_failure()
    {
        \Illuminate\Support\Facades\Log::shouldReceive('channel')
            ->with('security')
            ->never();

        $cashRegister = CashRegister::factory()->openToday()->create([
            'opened_by' => $this->user->id,
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}", [
                'closing_amount' => -50,
            ])->assertUnprocessable();
    }

    // test
    public function test_unified_close_audit_log_not_emitted_on_double_close()
    {
        $logger = \Mockery::mock();
        $logger->shouldReceive('info')
            ->once()
            ->with('cash_register.closed', \Mockery::any());
        \Illuminate\Support\Facades\Log::shouldReceive('channel')
            ->with('security')
            ->once()
            ->andReturn($logger);

        $cashRegister = CashRegister::factory()->openToday()->create([
            'organization_id' => $this->organization->id,
            'opened_by' => $this->user->id,
            'expected_amount' => 500.00,
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}", [
                'closing_amount' => 495.00,
            ])->assertOk();

        $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}", [
                'closing_amount' => 100.00,
            ])->assertUnprocessable();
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
                'register' => [
                    'id' => $cashRegister->id,
                    'opened_by' => [
                        'id' => $this->user->id,
                        'name' => $this->user->name,
                    ],
                ],
            ])
            ->assertJsonMissingPath('register.opened_by.email');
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
                'register' => [
                    'id',
                    'opened_by' => ['id', 'name'],
                ],
            ])
            ->assertJsonMissingPath('register.opened_by.email');
    }

    // test
    public function test_close_stale_route_returns_404()
    {
        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$cashRegister->id}/close-stale", [
                'reason' => 'Esqueci de fechar ontem',
            ])->assertNotFound();
    }

    // test
    public function test_close_stale_route_returns_404_for_attendant()
    {
        $attendant = User::factory()->create();
        $attendant->organizations()->updateExistingPivot($this->organization->id, ['role' => 'attendant']);

        $cashRegister = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
        ]);

        $this->actingAs($attendant)
            ->putJson("/api/cash-registers/{$cashRegister->id}/close-stale", [
                'reason' => 'Esqueci de fechar ontem',
            ])->assertNotFound();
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

        $response->assertOk()
            ->assertJsonStructure([
                '*' => [
                    'id',
                    'opened_by' => ['id', 'name'],
                ],
            ])
            ->assertJsonMissingPath('0.opened_by.email');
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

    // test
    public function test_bulk_close_iterates_unified_endpoint()
    {
        $register1 = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDays(3)->toDateString(),
            'expected_amount' => 100.00,
        ]);
        $register2 = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDays(2)->toDateString(),
            'expected_amount' => 200.00,
        ]);
        $register3 = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
            'expected_amount' => 300.00,
        ]);

        $response1 = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register1->id}", [
                'closing_amount' => 100.00,
                'closing_note' => 'shared reason',
            ]);
        $response1->assertOk()->assertJsonFragment(['status' => 'closed', 'difference_amount' => '0.00']);

        $response2 = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register2->id}", [
                'closing_amount' => 200.00,
                'closing_note' => 'shared reason',
            ]);
        $response2->assertOk()->assertJsonFragment(['status' => 'closed', 'difference_amount' => '0.00']);

        $response3 = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register3->id}", [
                'closing_amount' => 300.00,
                'closing_note' => 'shared reason',
            ]);
        $response3->assertOk()->assertJsonFragment(['status' => 'closed', 'difference_amount' => '0.00']);

        $this->assertDatabaseHas('cash_registers', [
            'id' => $register1->id,
            'status' => CashRegister::STATE_CLOSED,
            'counted_amount' => 100.00,
            'difference_amount' => 0.00,
            'closing_note' => 'shared reason',
            'closed_by' => $this->user->id,
        ]);
        $this->assertDatabaseHas('cash_registers', [
            'id' => $register2->id,
            'status' => CashRegister::STATE_CLOSED,
            'counted_amount' => 200.00,
            'difference_amount' => 0.00,
            'closing_note' => 'shared reason',
            'closed_by' => $this->user->id,
        ]);
        $this->assertDatabaseHas('cash_registers', [
            'id' => $register3->id,
            'status' => CashRegister::STATE_CLOSED,
            'counted_amount' => 300.00,
            'difference_amount' => 0.00,
            'closing_note' => 'shared reason',
            'closed_by' => $this->user->id,
        ]);
    }

    // test
    public function test_bulk_close_stops_on_first_422()
    {
        $register1 = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDays(2)->toDateString(),
            'expected_amount' => 100.00,
        ]);
        $register2 = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
            'expected_amount' => 200.00,
        ]);

        // Close the first register before the bulk loop would get to it
        $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register1->id}", [
                'closing_amount' => 100.00,
                'closing_note' => 'already closed',
            ])->assertOk();

        // First call returns 422 (already closed)
        $response1 = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register1->id}", [
                'closing_amount' => 100.00,
                'closing_note' => 'shared reason',
            ]);
        $response1->assertUnprocessable()
            ->assertJsonFragment(['message' => 'Caixa já está fechado'])
            ->assertJsonStructure(['cash_register_state']);

        // Second call still proceeds (still open)
        $response2 = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register2->id}", [
                'closing_amount' => 200.00,
                'closing_note' => 'shared reason',
            ]);
        $response2->assertOk()->assertJsonFragment(['status' => 'closed', 'difference_amount' => '0.00']);
    }

    // test
    public function test_bulk_close_respects_attendant_role()
    {
        $attendant = User::factory()->create();
        $attendant->organizations()->updateExistingPivot($this->organization->id, ['role' => 'attendant']);

        $register = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
            'expected_amount' => 150.00,
        ]);

        $response = $this->actingAs($attendant)
            ->putJson("/api/cash-registers/{$register->id}", [
                'closing_amount' => 150.00,
                'closing_note' => 'closed by attendant',
            ]);

        $response->assertOk()
            ->assertJsonFragment([
                'status' => 'closed',
                'difference_amount' => '0.00',
                'closing_note' => 'closed by attendant',
            ]);
    }
}
