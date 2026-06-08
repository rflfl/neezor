<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_admin_for_admin_role(): void
    {
        $user = User::factory()->create();
        $org = Organization::factory()->create();
        $user->organizations()->attach($org, ['role' => 'admin']);

        $role = $user->getRoleForOrganization($org);

        $this->assertEquals('admin', $role);
    }

    public function test_returns_attendant_for_attendant_role(): void
    {
        $user = User::factory()->create();
        $org = Organization::factory()->create();
        $user->organizations()->attach($org, ['role' => 'attendant']);

        $role = $user->getRoleForOrganization($org);

        $this->assertEquals('attendant', $role);
    }

    public function test_falls_back_to_attendant_for_unknown_role(): void
    {
        $user = User::factory()->create();
        $org = Organization::factory()->create();
        $user->organizations()->attach($org, ['role' => 'manager']);

        $role = $user->getRoleForOrganization($org);

        $this->assertEquals('attendant', $role);
    }

    public function test_falls_back_to_attendant_for_null_organization(): void
    {
        $user = User::factory()->create();

        $role = $user->getRoleForOrganization(null);

        $this->assertEquals('attendant', $role);
    }

    public function test_falls_back_to_attendant_when_user_not_associated(): void
    {
        $user = User::factory()->create();
        $org = Organization::factory()->create();

        $role = $user->getRoleForOrganization($org);

        $this->assertEquals('attendant', $role);
    }
}
