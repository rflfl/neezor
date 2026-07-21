<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\Professional;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsBasicPlan;
use Tests\TestCase;

class ProfessionalApiTest extends TestCase
{
    use RefreshDatabase;
    use SeedsBasicPlan;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    // test
    public function test_lists_professionals_for_authenticated_user()
    {
        Professional::factory()->count(3)->create();
        $otherOrg = Organization::factory()->create();
        Professional::factory()->create(['organization_id' => $otherOrg->id]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/professionals');

        $response->assertOk()
            ->assertJsonCount(3, 'data');
    }

    // test
    public function test_requires_authentication()
    {
        $this->getJson('/api/professionals')->assertUnauthorized();
    }

    // test
    public function test_creates_a_professional()
    {
        $data = [
            'name' => 'Carla Mendes',
            'phone' => '11988887777',
            'email' => 'carla@example.com',
            'default_commission_percentage' => 40,
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/professionals', $data);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Carla Mendes']);

        $this->assertDatabaseHas('professionals', [
            'name' => 'Carla Mendes',
            'phone' => '11988887777',
        ]);
    }

    // test
    public function test_requires_name_to_create()
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/professionals', [
                'phone' => '11988887777',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    // --- Cap enforcement (task_08) ---

    // test
    public function test_create_returns_cap_exceeded_422_when_at_max_professionals()
    {
        $this->seedBasicPlanWithCap(1, 'professionals');
        Professional::factory()->create(['organization_id' => $this->organization->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/professionals', [
                'name' => 'Second Professional',
            ]);

        $response->assertStatus(422)
            ->assertJsonFragment([
                'error' => 'plan_limit_exceeded',
                'resource' => 'professionals',
                'limit' => 1,
                'used' => 1,
            ]);

        $this->assertDatabaseCount('professionals', 1);
    }

    // test
    public function test_super_admin_bypasses_professional_cap()
    {
        $this->seedBasicPlanWithCap(0, 'professionals');

        $superAdmin = User::factory()->superAdmin()->create();
        TenantManager::clearCurrentTenant();

        $response = $this->actingAs($superAdmin)
            ->postJson('/api/professionals', [
                'name' => 'Super Admin Professional',
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Super Admin Professional']);
    }

    // test
    public function test_soft_deleted_professionals_do_not_count_toward_cap()
    {
        $this->seedBasicPlanWithCap(1, 'professionals');
        $softDeleted = Professional::factory()->create(['organization_id' => $this->organization->id]);
        $softDeleted->delete();

        $response = $this->actingAs($this->user)
            ->postJson('/api/professionals', [
                'name' => 'New Professional',
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'New Professional']);
    }

    // test
    public function test_create_response_shape_is_unchanged_below_cap()
    {
        $this->seedBasicPlanWithCap(10, 'professionals');

        $data = [
            'name' => 'Carla Mendes',
            'phone' => '11988887777',
            'email' => 'carla@example.com',
            'default_commission_percentage' => 40,
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/professionals', $data);

        $response->assertCreated()
            ->assertJsonStructure([
                'id',
                'name',
                'phone',
                'email',
                'default_commission_percentage',
                'organization_id',
                'created_at',
                'updated_at',
            ])
            ->assertJsonFragment(['name' => 'Carla Mendes'])
            ->assertJsonFragment(['organization_id' => $this->organization->id]);
    }

    // --- user_id linking (professional-user-linking) ---

    // test
    public function test_creates_a_professional_linked_to_a_user()
    {
        $attendant = User::factory()->create();

        $response = $this->actingAs($this->user)
            ->postJson('/api/professionals', [
                'name' => 'Carla Mendes',
                'user_id' => $attendant->id,
            ]);

        $response->assertCreated();
        $this->assertDatabaseHas('professionals', [
            'name' => 'Carla Mendes',
            'user_id' => $attendant->id,
        ]);
    }

    // test
    public function test_rejects_user_id_from_another_organization_on_create()
    {
        $otherOrg = Organization::factory()->create();
        $otherUser = User::factory()->create();
        TenantManager::getCurrentTenant()->users()->detach($otherUser->id);
        $otherOrg->users()->attach($otherUser->id, ['role' => 'attendant']);

        $response = $this->actingAs($this->user)
            ->postJson('/api/professionals', [
                'name' => 'Carla Mendes',
                'user_id' => $otherUser->id,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);
    }

    // test
    public function test_rejects_user_id_already_linked_to_another_professional_on_create()
    {
        $attendant = User::factory()->create();
        Professional::factory()->create(['user_id' => $attendant->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/professionals', [
                'name' => 'Segundo Vínculo',
                'user_id' => $attendant->id,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);
    }

    // test
    public function test_updates_a_professional_to_link_a_user()
    {
        $professional = Professional::factory()->create();
        $attendant = User::factory()->create();

        $response = $this->actingAs($this->user)
            ->putJson("/api/professionals/{$professional->id}", [
                'user_id' => $attendant->id,
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('professionals', [
            'id' => $professional->id,
            'user_id' => $attendant->id,
        ]);
    }

    // test
    public function test_updates_a_professional_to_unlink_a_user()
    {
        $attendant = User::factory()->create();
        $professional = Professional::factory()->create(['user_id' => $attendant->id]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/professionals/{$professional->id}", [
                'user_id' => null,
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('professionals', [
            'id' => $professional->id,
            'user_id' => null,
        ]);
    }

    // test
    public function test_rejects_user_id_already_linked_to_another_professional_on_update()
    {
        $attendant = User::factory()->create();
        Professional::factory()->create(['user_id' => $attendant->id]);
        $professional = Professional::factory()->create();

        $response = $this->actingAs($this->user)
            ->putJson("/api/professionals/{$professional->id}", [
                'user_id' => $attendant->id,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);
    }

    // test
    public function test_allows_keeping_the_same_user_id_on_update()
    {
        $attendant = User::factory()->create();
        $professional = Professional::factory()->create(['user_id' => $attendant->id]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/professionals/{$professional->id}", [
                'name' => 'Nome Atualizado',
                'user_id' => $attendant->id,
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('professionals', [
            'id' => $professional->id,
            'user_id' => $attendant->id,
            'name' => 'Nome Atualizado',
        ]);
    }
}
