<?php

namespace Tests\Unit\Policies;

use App\Models\Organization;
use App\Models\User;
use App\Policies\BillingPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingPolicyTest extends TestCase
{
    use RefreshDatabase;

    private BillingPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new BillingPolicy;
    }

    public function test_admin_can_change_billing_plan(): void
    {
        $organization = Organization::factory()->create();
        $admin = User::factory()->create();
        $admin->organizations()->attach($organization->id, ['role' => 'admin']);

        $this->assertTrue($this->policy->change($admin, $organization));
    }

    public function test_attendant_cannot_change_billing_plan(): void
    {
        $organization = Organization::factory()->create();
        $attendant = User::factory()->create();
        $attendant->organizations()->attach($organization->id, ['role' => 'attendant']);

        $this->assertFalse($this->policy->change($attendant, $organization));
    }

    public function test_non_member_cannot_change_billing_plan(): void
    {
        $organization = Organization::factory()->create();
        $outsider = User::factory()->create();

        $this->assertFalse($this->policy->change($outsider, $organization));
    }

    public function test_admin_can_view_billing_snapshot(): void
    {
        $organization = Organization::factory()->create();
        $admin = User::factory()->create();
        $admin->organizations()->attach($organization->id, ['role' => 'admin']);

        $this->assertTrue($this->policy->view($admin, $organization));
    }

    public function test_attendant_can_view_billing_snapshot(): void
    {
        $organization = Organization::factory()->create();
        $attendant = User::factory()->create();
        $attendant->organizations()->attach($organization->id, ['role' => 'attendant']);

        $this->assertTrue($this->policy->view($attendant, $organization));
    }

    public function test_non_member_cannot_view_billing_snapshot(): void
    {
        $organization = Organization::factory()->create();
        $outsider = User::factory()->create();

        $this->assertFalse($this->policy->view($outsider, $organization));
    }
}
