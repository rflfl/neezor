<?php

namespace Tests\Unit\Multitenancy;

use App\Models\Organization;
use App\Models\User;
use App\Multitenancy\UserCurrentOrganizationFinder;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class UserCurrentOrganizationFinderTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_null_when_user_is_unauthenticated(): void
    {
        $request = Request::create('https://neezor.app.br/api/test');
        $finder = new UserCurrentOrganizationFinder();

        $result = $finder->find($request);

        $this->assertNull($result);
    }

    public function test_uses_current_organization_id_when_set_and_active(): void
    {
        $userOrg = $this->organization;
        $otherOrg = Organization::factory()->create(['status' => 'active']);

        $user = User::factory()->create([
            'current_organization_id' => $otherOrg->id,
        ]);
        $user->organizations()->attach($userOrg, ['role' => 'admin']);
        $user->organizations()->attach($otherOrg, ['role' => 'admin']);

        $request = Request::create('https://neezor.app.br/api/test');
        $request->setUserResolver(fn () => $user);

        $finder = new UserCurrentOrganizationFinder();
        $result = $finder->find($request);

        $this->assertNotNull($result);
        $this->assertEquals($otherOrg->id, $result->id);
    }

    public function test_falls_back_to_first_associated_org_when_current_organization_id_is_null(): void
    {
        $user = User::factory()->create([
            'current_organization_id' => null,
        ]);

        $request = Request::create('https://neezor.app.br/api/test');
        $request->setUserResolver(fn () => $user);

        $finder = new UserCurrentOrganizationFinder();
        $result = $finder->find($request);

        $this->assertNotNull($result);
        $this->assertEquals($this->organization->id, $result->id);
    }

    public function test_returns_null_when_user_has_no_active_orgs(): void
    {
        TenantManager::clearCurrentTenant();

        $user = User::factory()->create([
            'current_organization_id' => null,
        ]);

        $request = Request::create('https://neezor.app.br/api/test');
        $request->setUserResolver(fn () => $user);

        $finder = new UserCurrentOrganizationFinder();
        $result = $finder->find($request);

        $this->assertNull($result);
    }

    public function test_ignores_inactive_current_organization_and_falls_back(): void
    {
        $inactiveOrg = Organization::factory()->create(['status' => 'inactive']);

        $user = User::factory()->create([
            'current_organization_id' => $inactiveOrg->id,
        ]);
        $user->organizations()->attach($this->organization, ['role' => 'admin']);
        $user->organizations()->attach($inactiveOrg, ['role' => 'admin']);

        $request = Request::create('https://neezor.app.br/api/test');
        $request->setUserResolver(fn () => $user);

        $finder = new UserCurrentOrganizationFinder();
        $result = $finder->find($request);

        $this->assertNotNull($result);
        $this->assertEquals($this->organization->id, $result->id);
    }
}
