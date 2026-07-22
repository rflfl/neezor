<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationUserApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_lists_users_of_the_current_organization(): void
    {
        $organization = TenantManager::getCurrentTenant();
        $attendant = User::factory()->create();
        // UserFactory auto-attaches new users to the current tenant as admin; adjust the role.
        $organization->users()->updateExistingPivot($attendant->id, ['role' => 'attendant']);

        $response = $this->actingAs($this->user)->getJson('/api/organization/users');

        $response->assertOk();
        $response->assertJsonStructure(['*' => ['id', 'name', 'email', 'role']]);

        $ids = collect($response->json())->pluck('id')->toArray();
        $this->assertContains($attendant->id, $ids);
        $this->assertContains($this->user->id, $ids);
    }

    public function test_includes_role_from_pivot(): void
    {
        $organization = TenantManager::getCurrentTenant();
        $attendant = User::factory()->create();
        $organization->users()->updateExistingPivot($attendant->id, ['role' => 'attendant']);

        $response = $this->actingAs($this->user)->getJson('/api/organization/users');

        $response->assertOk();
        $row = collect($response->json())->firstWhere('id', $attendant->id);
        $this->assertEquals('attendant', $row['role']);
    }

    public function test_excludes_users_from_other_organizations(): void
    {
        $organization = TenantManager::getCurrentTenant();
        $otherOrg = Organization::factory()->create();
        $otherUser = User::factory()->create();
        // UserFactory auto-attaches new users to the current tenant as admin;
        // detach so this user belongs ONLY to otherOrg for this boundary check.
        $organization->users()->detach($otherUser->id);
        $otherOrg->users()->attach($otherUser->id, ['role' => 'admin']);

        $response = $this->actingAs($this->user)->getJson('/api/organization/users');

        $response->assertOk();
        $ids = collect($response->json())->pluck('id')->toArray();
        $this->assertNotContains($otherUser->id, $ids);
    }

    public function test_requires_authentication(): void
    {
        $response = $this->getJson('/api/organization/users');

        $response->assertUnauthorized();
    }
}
