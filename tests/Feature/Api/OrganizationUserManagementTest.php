<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationUserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $attendant;

    protected function setUp(): void
    {
        parent::setUp();

        // UserFactory::afterCreating already attaches new users to the current tenant with
        // role=admin and sets current_organization_id — no need to attach again.
        $this->admin = User::factory()->create();

        $this->attendant = User::factory()->create();
        $this->attendant->organizations()->updateExistingPivot($this->organization->id, ['role' => 'attendant']);
    }

    public function test_admin_can_promote_attendant_to_admin()
    {
        $response = $this->actingAs($this->admin)
            ->putJson("/api/organization/users/{$this->attendant->id}", ['role' => 'admin']);

        $response->assertOk();
        $this->assertSame('admin', $this->attendant->fresh()->getRoleForOrganization($this->organization));
    }

    public function test_admin_can_demote_admin_to_attendant_when_another_admin_remains()
    {
        $secondAdmin = User::factory()->create();

        $response = $this->actingAs($this->admin)
            ->putJson("/api/organization/users/{$secondAdmin->id}", ['role' => 'attendant']);

        $response->assertOk();
        $this->assertSame('attendant', $secondAdmin->fresh()->getRoleForOrganization($this->organization));
    }

    public function test_cannot_demote_the_only_admin()
    {
        $response = $this->actingAs($this->admin)
            ->putJson("/api/organization/users/{$this->admin->id}", ['role' => 'attendant']);

        $response->assertUnprocessable();
        $this->assertSame('admin', $this->admin->fresh()->getRoleForOrganization($this->organization));
    }

    public function test_attendant_cannot_change_roles()
    {
        $response = $this->actingAs($this->attendant)
            ->putJson("/api/organization/users/{$this->admin->id}", ['role' => 'attendant']);

        $response->assertForbidden();
    }

    public function test_update_rejects_invalid_role()
    {
        $response = $this->actingAs($this->admin)
            ->putJson("/api/organization/users/{$this->attendant->id}", ['role' => 'owner']);

        $response->assertUnprocessable()->assertJsonValidationErrors(['role']);
    }

    public function test_update_returns_404_for_user_outside_current_organization()
    {
        // UserFactory auto-attaches to the current tenant — detach to get a genuine outsider.
        $outsider = User::factory()->create();
        $outsider->organizations()->detach($this->organization->id);

        $response = $this->actingAs($this->admin)
            ->putJson("/api/organization/users/{$outsider->id}", ['role' => 'admin']);

        $response->assertNotFound();
    }

    public function test_admin_can_remove_attendant()
    {
        $response = $this->actingAs($this->admin)
            ->deleteJson("/api/organization/users/{$this->attendant->id}");

        $response->assertNoContent();
        $this->assertFalse($this->attendant->fresh()->belongsToOrganization($this->organization->id));
    }

    public function test_cannot_remove_the_only_admin()
    {
        $response = $this->actingAs($this->admin)
            ->deleteJson("/api/organization/users/{$this->admin->id}");

        $response->assertUnprocessable();
        $this->assertTrue($this->admin->fresh()->belongsToOrganization($this->organization->id));
    }

    public function test_attendant_cannot_remove_members()
    {
        $response = $this->actingAs($this->attendant)
            ->deleteJson("/api/organization/users/{$this->admin->id}");

        $response->assertForbidden();
    }

    public function test_removing_user_clears_current_organization_id_when_it_was_the_removed_org()
    {
        $otherOrg = Organization::factory()->create();
        $this->attendant->organizations()->attach($otherOrg, ['role' => 'attendant']);

        $this->actingAs($this->admin)
            ->deleteJson("/api/organization/users/{$this->attendant->id}")
            ->assertNoContent();

        $this->assertSame($otherOrg->id, $this->attendant->fresh()->current_organization_id);
    }

    public function test_removing_user_sets_current_organization_id_to_null_when_no_other_org_remains()
    {
        $this->actingAs($this->admin)
            ->deleteJson("/api/organization/users/{$this->attendant->id}")
            ->assertNoContent();

        $this->assertNull($this->attendant->fresh()->current_organization_id);
    }
}
