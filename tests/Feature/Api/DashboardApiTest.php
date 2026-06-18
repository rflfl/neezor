<?php

namespace Tests\Feature\Api;

use App\Models\CashRegister;
use App\Models\User;
use App\Services\CashRegisterStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_dashboard_open_cash_register_state_open_for_today(): void
    {
        $register = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->toDateString(),
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/dashboard');

        $response->assertOk();
        $response->assertJson([
            'open_cash_register' => [
                'state' => CashRegisterStatus::STATE_OPEN,
                'register' => ['id' => $register->id],
            ],
        ]);
    }

    public function test_dashboard_open_cash_register_state_stale_for_yesterday(): void
    {
        $register = CashRegister::factory()->create([
            'opened_by' => $this->user->id,
            'status' => CashRegister::STATE_OPEN,
            'open_date' => today()->subDay()->toDateString(),
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/dashboard');

        $response->assertOk();
        $response->assertJson([
            'open_cash_register' => [
                'state' => CashRegisterStatus::STATE_STALE,
            ],
        ]);
        $response->assertJsonStructure([
            'open_cash_register' => [
                'state',
                'register' => ['id'],
            ],
        ]);
    }

    public function test_dashboard_open_cash_register_state_closed_when_no_open_register(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/dashboard');

        $response->assertOk();
        $response->assertJson([
            'open_cash_register' => [
                'state' => CashRegisterStatus::STATE_CLOSED,
            ],
        ]);
        $response->assertJsonMissingPath('open_cash_register.register');
    }
}
