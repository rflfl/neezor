<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_switch_to_organization_they_belong_to()
    {
        $user = User::factory()->create();
        $otherOrg = Organization::factory()->create();
        $user->organizations()->attach($otherOrg, ['role' => 'attendant']);

        $response = $this->actingAs($user)
            ->postJson('/api/organization/switch', ['organization_id' => $otherOrg->id]);

        $response->assertOk();
        $this->assertSame($otherOrg->id, $user->fresh()->current_organization_id);
    }

    public function test_user_cannot_switch_to_organization_they_do_not_belong_to()
    {
        $user = User::factory()->create();
        $foreignOrg = Organization::factory()->create();
        $originalOrgId = $user->fresh()->current_organization_id;

        $response = $this->actingAs($user)
            ->postJson('/api/organization/switch', ['organization_id' => $foreignOrg->id]);

        $response->assertForbidden();
        $this->assertSame($originalOrgId, $user->fresh()->current_organization_id);
    }

    public function test_switch_requires_authentication()
    {
        $org = Organization::factory()->create();

        $this->postJson('/api/organization/switch', ['organization_id' => $org->id])
            ->assertUnauthorized();
    }

    public function test_shared_props_include_users_organizations_when_multiple()
    {
        $user = User::factory()->create();
        $secondOrg = Organization::factory()->create(['name' => 'Segunda Org']);
        $user->organizations()->attach($secondOrg, ['role' => 'attendant']);

        $response = $this->actingAs($user)->withoutVite()->get('/dashboard');

        $response->assertInertia(fn ($page) => $page
            ->has('auth.user.organizations', 2)
        );
    }

    public function test_shared_props_omit_organizations_list_shape_for_single_org_user()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->withoutVite()->get('/dashboard');

        $response->assertInertia(fn ($page) => $page
            ->has('auth.user.organizations', 1)
        );
    }
}
