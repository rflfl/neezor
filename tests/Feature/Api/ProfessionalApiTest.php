<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\Plan;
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

    private function seedBasicPlanWithCap(int $maxProfessionals): Plan
    {
        return $this->seedBasicPlanWithCapForKey($maxProfessionals, 'max_professionals');
    }

    // test
    public function test_create_returns_cap_exceeded_422_when_at_max_professionals()
    {
        $this->seedBasicPlanWithCap(1);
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
        $this->seedBasicPlanWithCap(0);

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
        $this->seedBasicPlanWithCap(1);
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
        $this->seedBasicPlanWithCap(10);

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
}
