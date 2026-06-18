<?php

namespace Tests\Unit\Models\Concerns;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class BelongsToOrganizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        TenantManager::clearCurrentTenant();
    }

    public function test_creating_throws_when_organization_id_missing_and_no_tenant(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Subscription must be created with an explicit organization_id');

        Subscription::create([
            'plan_id' => Plan::factory()->create()->id,
            'status' => 'active',
        ]);
    }

    public function test_creating_with_explicit_organization_id_succeeds_without_tenant(): void
    {
        $org = Organization::factory()->create();
        $plan = Plan::factory()->create();

        $subscription = Subscription::create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        $this->assertSame($org->id, $subscription->organization_id);
    }

    public function test_creating_falls_back_to_current_tenant_when_organization_id_omitted(): void
    {
        $org = Organization::factory()->create();
        TenantManager::setCurrentTenant($org);

        $plan = Plan::factory()->create();

        $subscription = Subscription::create([
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        $this->assertSame($org->id, $subscription->organization_id);
    }

    public function test_creating_prefers_explicit_organization_id_over_current_tenant(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        TenantManager::setCurrentTenant($orgA);

        $plan = Plan::factory()->create();

        $subscription = Subscription::create([
            'organization_id' => $orgB->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        $this->assertSame($orgB->id, $subscription->organization_id);
    }
}
