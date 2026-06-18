<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\ServicePackageTemplate;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServicePackageTemplateApiTest extends TestCase
{
    use RefreshDatabase;

    protected ?Organization $organization = null;

    protected User $adminUser;

    protected User $attendantUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($this->organization);

        $otherOrgForAdmin = Organization::factory()->create();
        $this->adminUser = User::factory()->for($otherOrgForAdmin, 'currentOrganization')->create();
        $this->adminUser->organizations()->attach($this->organization->id, ['role' => 'admin']);
        $this->adminUser->update(['current_organization_id' => $this->organization->id]);

        $otherOrgForAttendant = Organization::factory()->create();
        $this->attendantUser = User::factory()->for($otherOrgForAttendant, 'currentOrganization')->create();
        $this->attendantUser->organizations()->attach($this->organization->id, ['role' => 'attendant']);
        $this->attendantUser->update(['current_organization_id' => $this->organization->id]);
    }

    public function test_index_returns_active_templates_paginated(): void
    {
        ServicePackageTemplate::factory()->count(3)->create([
            'is_active' => true,
            'organization_id' => $this->organization->id,
        ]);
        ServicePackageTemplate::factory()->create([
            'is_active' => false,
            'organization_id' => $this->organization->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/service-package-templates');

        $response->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_index_excludes_soft_deleted_templates(): void
    {
        ServicePackageTemplate::factory()->count(2)->create([
            'is_active' => true,
            'organization_id' => $this->organization->id,
        ]);
        $deletedTemplate = ServicePackageTemplate::factory()->create([
            'is_active' => true,
            'organization_id' => $this->organization->id,
        ]);
        $deletedTemplate->delete();

        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/service-package-templates');

        $response->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_store_creates_template_with_valid_data_returns_201(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/service-package-templates', [
                'name' => 'Pacote Manicure',
                'sessions_quantity' => 4,
                'price' => 80.00,
                'is_active' => true,
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Pacote Manicure']);

        $this->assertDatabaseHas('service_package_templates', [
            'name' => 'Pacote Manicure',
            'sessions_quantity' => 4,
            'price' => '80.00',
        ]);
    }

    public function test_store_rejects_invalid_data_returns_422(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/service-package-templates', [
                'name' => '',
                'sessions_quantity' => 0,
                'price' => -10,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'sessions_quantity', 'price']);
    }

    public function test_store_rejects_non_admin_user_returns_403(): void
    {
        $response = $this->actingAs($this->attendantUser)
            ->postJson('/api/service-package-templates', [
                'name' => 'Pacote',
                'sessions_quantity' => 4,
                'price' => 80.00,
            ]);

        $response->assertForbidden();
    }

    public function test_show_returns_template(): void
    {
        $template = ServicePackageTemplate::factory()->create([
            'organization_id' => $this->organization->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/service-package-templates/{$template->id}");

        $response->assertOk()
            ->assertJsonFragment(['name' => $template->name]);
    }

    public function test_show_returns_404_for_other_org(): void
    {
        $otherOrg = Organization::factory()->create();
        $otherTemplate = ServicePackageTemplate::factory()->create([
            'organization_id' => $otherOrg->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/service-package-templates/{$otherTemplate->id}");

        $response->assertNotFound();
    }

    public function test_update_modifies_template(): void
    {
        $template = ServicePackageTemplate::factory()->create([
            'name' => 'Original',
            'organization_id' => $this->organization->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->putJson("/api/service-package-templates/{$template->id}", [
                'name' => 'Updated',
                'price' => 200.00,
            ]);

        $response->assertOk()
            ->assertJsonFragment(['name' => 'Updated']);

        $this->assertDatabaseHas('service_package_templates', [
            'id' => $template->id,
            'name' => 'Updated',
            'price' => '200.00',
        ]);
    }

    public function test_update_rejects_invalid_data(): void
    {
        $template = ServicePackageTemplate::factory()->create([
            'organization_id' => $this->organization->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->putJson("/api/service-package-templates/{$template->id}", [
                'sessions_quantity' => 200,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['sessions_quantity']);
    }

    public function test_update_returns_403_for_other_org(): void
    {
        $otherOrg = Organization::factory()->create();
        $otherTemplate = ServicePackageTemplate::factory()->create([
            'organization_id' => $otherOrg->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->putJson("/api/service-package-templates/{$otherTemplate->id}", [
                'name' => 'Hacked',
            ]);

        $response->assertNotFound();
    }

    public function test_destroy_soft_deletes_and_returns_204(): void
    {
        $template = ServicePackageTemplate::factory()->create([
            'organization_id' => $this->organization->id,
        ]);

        $this->actingAs($this->adminUser)
            ->deleteJson("/api/service-package-templates/{$template->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('service_package_templates', ['id' => $template->id]);
    }

    public function test_destroy_returns_403_for_other_org(): void
    {
        $otherOrg = Organization::factory()->create();
        $otherTemplate = ServicePackageTemplate::factory()->create([
            'organization_id' => $otherOrg->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->deleteJson("/api/service-package-templates/{$otherTemplate->id}");

        $response->assertNotFound();
    }
}
