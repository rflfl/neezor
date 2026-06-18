<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ServicePackagePoliciesTest extends TestCase
{
    use RefreshDatabase;

    protected ?Organization $organization = null;

    protected ?User $adminUser = null;

    protected ?User $attendantUser = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($this->organization);

        $otherOrgForAdmin = Organization::factory()->create();
        $this->adminUser = User::factory()->for($otherOrgForAdmin, 'currentOrganization')->create();
        $this->adminUser->organizations()->attach($this->organization->id, ['role' => 'admin']);

        $otherOrgForAttendant = Organization::factory()->create();
        $this->attendantUser = User::factory()->for($otherOrgForAttendant, 'currentOrganization')->create();
        $this->attendantUser->organizations()->attach($this->organization->id, ['role' => 'attendant']);
    }

    public function test_admin_can_create_template_via_policy()
    {
        $this->actingAs($this->adminUser);

        $canCreate = Gate::allows('create', ServicePackageTemplate::class);

        $this->assertTrue($canCreate);
    }

    public function test_non_admin_cannot_create_template_via_policy()
    {
        $this->actingAs($this->attendantUser);

        $canCreate = Gate::allows('create', ServicePackageTemplate::class);

        $this->assertFalse($canCreate);
    }

    public function test_admin_can_view_templates_in_their_organization()
    {
        $this->actingAs($this->adminUser);
        $template = ServicePackageTemplate::factory()->create(['organization_id' => $this->organization->id]);

        $canView = Gate::allows('view', $template);

        $this->assertTrue($canView);
    }

    public function test_admin_cannot_view_templates_from_other_organizations()
    {
        $this->actingAs($this->adminUser);
        $otherOrg = Organization::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['organization_id' => $otherOrg->id]);

        $canView = Gate::allows('view', $template);

        $this->assertFalse($canView);
    }

    public function test_attendant_can_view_templates_in_their_organization()
    {
        $this->actingAs($this->attendantUser);
        $template = ServicePackageTemplate::factory()->create(['organization_id' => $this->organization->id]);

        $canView = Gate::allows('view', $template);

        $this->assertTrue($canView);
    }

    public function test_admin_can_update_templates_in_their_organization()
    {
        $this->actingAs($this->adminUser);
        $template = ServicePackageTemplate::factory()->create(['organization_id' => $this->organization->id]);

        $canUpdate = Gate::allows('update', $template);

        $this->assertTrue($canUpdate);
    }

    public function test_admin_cannot_update_templates_from_other_organizations()
    {
        $this->actingAs($this->adminUser);
        $otherOrg = Organization::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['organization_id' => $otherOrg->id]);

        $canUpdate = Gate::allows('update', $template);

        $this->assertFalse($canUpdate);
    }

    public function test_admin_can_delete_templates_in_their_organization()
    {
        $this->actingAs($this->adminUser);
        $template = ServicePackageTemplate::factory()->create(['organization_id' => $this->organization->id]);

        $canDelete = Gate::allows('delete', $template);

        $this->assertTrue($canDelete);
    }

    public function test_admin_cannot_delete_templates_from_other_organizations()
    {
        $this->actingAs($this->adminUser);
        $otherOrg = Organization::factory()->create();
        $template = ServicePackageTemplate::factory()->create(['organization_id' => $otherOrg->id]);

        $canDelete = Gate::allows('delete', $template);

        $this->assertFalse($canDelete);
    }

    public function test_admin_can_create_purchase_via_policy()
    {
        $this->actingAs($this->adminUser);

        $canCreate = Gate::allows('create', ServicePackagePurchase::class);

        $this->assertTrue($canCreate);
    }

    public function test_non_admin_cannot_create_purchase_via_policy()
    {
        $this->actingAs($this->attendantUser);

        $canCreate = Gate::allows('create', ServicePackagePurchase::class);

        $this->assertFalse($canCreate);
    }

    public function test_admin_can_view_purchases_in_their_organization()
    {
        $this->actingAs($this->adminUser);
        $purchase = ServicePackagePurchase::factory()->create(['organization_id' => $this->organization->id]);

        $canView = Gate::allows('view', $purchase);

        $this->assertTrue($canView);
    }

    public function test_admin_cannot_view_purchases_from_other_organizations()
    {
        $this->actingAs($this->adminUser);
        $otherOrg = Organization::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create(['organization_id' => $otherOrg->id]);

        $canView = Gate::allows('view', $purchase);

        $this->assertFalse($canView);
    }

    public function test_unauthenticated_requests_are_rejected()
    {
        $response = $this->getJson('/api/services');

        $response->assertUnauthorized();
    }

    public function test_policies_correctly_enforce_admin_only_create()
    {
        $this->actingAs($this->adminUser);
        $this->assertTrue(Gate::allows('create', ServicePackageTemplate::class));
        $this->assertTrue(Gate::allows('create', ServicePackagePurchase::class));

        $this->actingAs($this->attendantUser);
        $this->assertFalse(Gate::allows('create', ServicePackageTemplate::class));
        $this->assertFalse(Gate::allows('create', ServicePackagePurchase::class));
    }

    public function test_policies_enforce_organization_isolation()
    {
        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);

        $otherOrgAdmin = User::factory()->for($otherOrg, 'currentOrganization')->create();
        $otherOrgAdmin->organizations()->attach($otherOrg->id, ['role' => 'admin']);

        $this->actingAs($otherOrgAdmin);

        $origOrg = $this->organization;
        $template = ServicePackageTemplate::factory()->create(['organization_id' => $origOrg->id]);

        $canView = Gate::allows('view', $template);

        $this->assertFalse($canView);
    }
}
