<?php

namespace Tests\Feature\Api;

use App\Models\CashRegister;
use App\Models\User;
use App\Services\CashRegisterStatus;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CloseCashRegisterRequestTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_current_day_register_without_note_succeeds(): void
    {
        $register = CashRegister::factory()->openToday()->create([
            'opened_by' => $this->user->id,
            'expected_amount' => 500.00,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register->id}", [
                'closing_amount' => 500.00,
            ]);

        $response->assertOk()
            ->assertJson(['status' => CashRegister::STATE_CLOSED]);

        $this->assertDatabaseHas('cash_registers', [
            'id' => $register->id,
            'status' => CashRegister::STATE_CLOSED,
            'closing_note' => null,
        ]);
    }

    public function test_current_day_register_with_note_succeeds(): void
    {
        $register = CashRegister::factory()->openToday()->create([
            'opened_by' => $this->user->id,
            'expected_amount' => 500.00,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register->id}", [
                'closing_amount' => 500.00,
                'closing_note' => 'Fechamento normal',
            ]);

        $response->assertOk()
            ->assertJson([
                'status' => CashRegister::STATE_CLOSED,
                'closing_note' => 'Fechamento normal',
            ]);

        $this->assertDatabaseHas('cash_registers', [
            'id' => $register->id,
            'status' => CashRegister::STATE_CLOSED,
            'closing_note' => 'Fechamento normal',
        ]);
    }

    public function test_stale_register_without_note_returns_422(): void
    {
        $register = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => Carbon::today()->subDays(2)->toDateString(),
            'expected_amount' => 500.00,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register->id}", [
                'closing_amount' => 500.00,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['closing_note']);
    }

    public function test_stale_register_with_short_note_returns_422(): void
    {
        $register = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => Carbon::today()->subDays(2)->toDateString(),
            'expected_amount' => 500.00,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register->id}", [
                'closing_amount' => 500.00,
                'closing_note' => 'abc',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['closing_note']);
    }

    public function test_stale_register_with_valid_note_succeeds(): void
    {
        $register = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => Carbon::today()->subDays(2)->toDateString(),
            'expected_amount' => 500.00,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register->id}", [
                'closing_amount' => 500.00,
                'closing_note' => 'Esqueci de fechar ontem',
            ]);

        $response->assertOk()
            ->assertJson([
                'status' => CashRegister::STATE_CLOSED,
                'closing_note' => 'Esqueci de fechar ontem',
            ]);

        $this->assertDatabaseHas('cash_registers', [
            'id' => $register->id,
            'status' => CashRegister::STATE_CLOSED,
            'closing_note' => 'Esqueci de fechar ontem',
        ]);
    }

    public function test_missing_closing_amount_returns_422(): void
    {
        $register = CashRegister::factory()->openToday()->create([
            'opened_by' => $this->user->id,
            'expected_amount' => 500.00,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register->id}", []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['closing_amount']);
    }

    public function test_negative_closing_amount_returns_422(): void
    {
        $register = CashRegister::factory()->openToday()->create([
            'opened_by' => $this->user->id,
            'expected_amount' => 500.00,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register->id}", [
                'closing_amount' => -10,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['closing_amount']);
    }

    public function test_boundary_at_business_day_rollover(): void
    {
        $businessDay = CashRegisterStatus::currentBusinessDay();

        $register = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => $businessDay,
            'expected_amount' => 500.00,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/cash-registers/{$register->id}", [
                'closing_amount' => 500.00,
            ]);

        $response->assertOk()
            ->assertJson(['status' => CashRegister::STATE_CLOSED]);
    }
}
