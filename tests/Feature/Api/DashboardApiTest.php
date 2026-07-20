<?php

namespace Tests\Feature\Api;

use App\Models\User;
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

    public function test_dashboard_response_has_no_open_cash_register_key(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/dashboard');

        $response->assertOk();
        $response->assertJsonMissingPath('open_cash_register');
    }

    public function test_dashboard_returns_expected_structure(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/dashboard');

        $response->assertOk();
        $response->assertJsonStructure([
            'day' => ['revenue', 'commission', 'services', 'customers'],
            'month' => ['revenue', 'commission', 'salon', 'services', 'avg_ticket'],
            'top_services',
            'top_professionals',
            'last_7_days' => ['labels', 'revenue', 'commission'],
            'stats' => ['total_customers', 'total_professionals', 'total_services'],
        ]);
    }
}
