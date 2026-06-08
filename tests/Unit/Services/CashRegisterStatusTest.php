<?php

namespace Tests\Unit\Services;

use App\Models\CashRegister;
use App\Models\Organization;
use App\Services\CashRegisterStatus;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashRegisterStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        TenantManager::clearCurrentTenant();
        parent::tearDown();
    }

    public function test_returns_state_closed_when_no_tenant_set(): void
    {
        TenantManager::clearCurrentTenant();

        $result = CashRegisterStatus::current();

        $this->assertEquals(CashRegisterStatus::STATE_CLOSED, $result['state']);
        $this->assertArrayNotHasKey('register', $result);
    }

    public function test_returns_state_closed_when_no_open_register_exists(): void
    {
        $result = CashRegisterStatus::current();

        $this->assertEquals(CashRegisterStatus::STATE_CLOSED, $result['state']);
        $this->assertArrayNotHasKey('register', $result);
    }

    public function test_returns_state_open_when_open_register_exists_for_today(): void
    {
        CashRegister::factory()->create([
            'open_date' => today()->toDateString(),
            'status' => CashRegister::STATE_OPEN,
        ]);

        $result = CashRegisterStatus::current();

        $this->assertEquals(CashRegisterStatus::STATE_OPEN, $result['state']);
        $this->assertArrayHasKey('register', $result);
        $this->assertInstanceOf(CashRegister::class, $result['register']);
    }

    public function test_returns_state_stale_when_open_register_exists_for_yesterday(): void
    {
        CashRegister::factory()->create([
            'open_date' => today()->subDay()->toDateString(),
            'status' => CashRegister::STATE_OPEN,
        ]);

        $result = CashRegisterStatus::current();

        $this->assertEquals(CashRegisterStatus::STATE_STALE, $result['state']);
        $this->assertArrayHasKey('register', $result);
        $this->assertInstanceOf(CashRegister::class, $result['register']);
    }

    public function test_prefers_state_open_over_state_stale_when_both_exist(): void
    {
        CashRegister::factory()->create([
            'open_date' => today()->subDay()->toDateString(),
            'status' => CashRegister::STATE_OPEN,
        ]);

        CashRegister::factory()->create([
            'open_date' => today()->toDateString(),
            'status' => CashRegister::STATE_OPEN,
        ]);

        $result = CashRegisterStatus::current();

        $this->assertEquals(CashRegisterStatus::STATE_OPEN, $result['state']);
    }

    public function test_business_day_boundary_before_0300_returns_previous_day(): void
    {
        Carbon::setTestNow(Carbon::now()->startOfDay()->addHours(2)->addMinutes(30));

        $businessDay = CashRegisterStatus::currentBusinessDay();
        $this->assertEquals(Carbon::yesterday()->toDateString(), $businessDay);
    }

    public function test_business_day_boundary_at_0300_returns_today(): void
    {
        Carbon::setTestNow(Carbon::now()->startOfDay()->addHours(3));

        $businessDay = CashRegisterStatus::currentBusinessDay();
        $this->assertEquals(Carbon::today()->toDateString(), $businessDay);
    }

    public function test_business_day_boundary_after_0300_returns_today(): void
    {
        Carbon::setTestNow(Carbon::now()->startOfDay()->addHours(3)->addMinutes(1));

        $businessDay = CashRegisterStatus::currentBusinessDay();
        $this->assertEquals(Carbon::today()->toDateString(), $businessDay);
    }

    public function test_does_not_leak_across_tenants(): void
    {
        CashRegister::factory()->create([
            'open_date' => today()->toDateString(),
            'status' => CashRegister::STATE_OPEN,
        ]);

        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);

        $result = CashRegisterStatus::current();

        $this->assertEquals(CashRegisterStatus::STATE_CLOSED, $result['state']);
        $this->assertArrayNotHasKey('register', $result);
    }

    public function test_stale_returns_open_registers_from_previous_days(): void
    {
        $register = CashRegister::factory()->create([
            'open_date' => today()->subDay()->toDateString(),
            'status' => CashRegister::STATE_OPEN,
        ]);

        CashRegister::factory()->create([
            'open_date' => today()->subDays(2)->toDateString(),
            'status' => CashRegister::STATE_OPEN,
        ]);

        $result = CashRegisterStatus::stale();

        $this->assertCount(2, $result);
        $this->assertTrue($result->contains('id', $register->id));
    }

    public function test_stale_does_not_include_today_open_register(): void
    {
        CashRegister::factory()->create([
            'open_date' => today()->toDateString(),
            'status' => CashRegister::STATE_OPEN,
        ]);

        $result = CashRegisterStatus::stale();

        $this->assertCount(0, $result);
    }

    public function test_stale_returns_empty_collection_when_no_tenant(): void
    {
        TenantManager::clearCurrentTenant();

        $result = CashRegisterStatus::stale();

        $this->assertCount(0, $result);
    }

    public function test_stale_does_not_leak_across_tenants(): void
    {
        CashRegister::factory()->create([
            'open_date' => today()->subDay()->toDateString(),
            'status' => CashRegister::STATE_OPEN,
        ]);

        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);

        $result = CashRegisterStatus::stale();

        $this->assertCount(0, $result);
    }

    public function test_returns_state_open_with_full_register_payload(): void
    {
        $register = CashRegister::factory()->create([
            'open_date' => today()->toDateString(),
            'status' => CashRegister::STATE_OPEN,
        ]);

        $result = CashRegisterStatus::current();

        $this->assertEquals(CashRegisterStatus::STATE_OPEN, $result['state']);
        $this->assertNotNull($result['register']->id);
        $this->assertNotNull($result['register']->open_date);
        $this->assertNotNull($result['register']->expected_amount);
        $this->assertEquals(CashRegister::STATE_OPEN, $result['register']->status);
    }
}
