<?php

namespace Tests\Feature;

use App\Http\Middleware\TenantMiddleware;
use App\Models\Organization;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TenantMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantManager::clearCurrentTenant();
        parent::tearDown();
    }

    public function test_subdomain_sets_tenant_when_user_belongs_to_resolved_org(): void
    {
        $subdomainOrg = Organization::factory()->create([
            'slug' => 'cliente',
            'status' => 'active',
        ]);

        $user = User::factory()->create([
            'current_organization_id' => $subdomainOrg->id,
        ]);
        $user->organizations()->attach($subdomainOrg, ['role' => 'admin']);

        $request = Request::create('https://cliente.neezor.app.br/api/test');
        $request->setUserResolver(fn () => $user);

        TenantManager::clearCurrentTenant();
        $this->callMiddleware($request);

        $this->assertNotNull(TenantManager::getCurrentTenant());
        $this->assertEquals($subdomainOrg->id, TenantManager::getCurrentTenant()->id);
    }

    public function test_subdomain_falls_back_to_user_org_when_user_does_not_belong(): void
    {
        $subdomainOrg = Organization::factory()->create([
            'slug' => 'neezor',
            'status' => 'active',
        ]);

        $userOrg = Organization::factory()->create([
            'slug' => 'tais-lemes',
            'status' => 'active',
        ]);

        $user = User::factory()->create([
            'current_organization_id' => $userOrg->id,
        ]);
        $user->organizations()->attach($userOrg, ['role' => 'admin']);

        $request = Request::create('https://neezor.app.br/api/test');
        $request->setUserResolver(fn () => $user);

        TenantManager::clearCurrentTenant();
        $this->callMiddleware($request);

        $current = TenantManager::getCurrentTenant();
        $this->assertNotNull($current);
        $this->assertEquals($userOrg->id, $current->id);
        $this->assertNotEquals($subdomainOrg->id, $current->id);
    }

    public function test_no_subdomain_falls_back_to_user_organization_finder(): void
    {
        $userOrg = Organization::factory()->create([
            'slug' => 'tais-lemes',
            'status' => 'active',
        ]);

        $user = User::factory()->create([
            'current_organization_id' => $userOrg->id,
        ]);
        $user->organizations()->attach($userOrg, ['role' => 'admin']);

        $request = Request::create('https://neezor.app.br/api/test');
        $request->setUserResolver(fn () => $user);

        TenantManager::clearCurrentTenant();
        $this->callMiddleware($request);

        $this->assertEquals($userOrg->id, TenantManager::getCurrentTenant()->id);
    }

    public function test_aborts_403_when_no_tenant_can_be_resolved(): void
    {
        TenantManager::clearCurrentTenant();

        $user = User::factory()->create([
            'current_organization_id' => null,
        ]);

        $request = Request::create('https://neezor.app.br/api/test');
        $request->setUserResolver(fn () => $user);

        try {
            $this->callMiddleware($request);
            $this->fail('Expected HttpException to be thrown.');
        } catch (HttpException $e) {
            $this->assertEquals(403, $e->getStatusCode());
            $this->assertStringContainsString('No organization context', $e->getMessage());
        }
    }

    public function test_aborts_403_when_user_is_unauthenticated_and_no_subdomain(): void
    {
        TenantManager::clearCurrentTenant();

        $request = Request::create('https://neezor.app.br/api/test');

        try {
            $this->callMiddleware($request);
            $this->fail('Expected HttpException to be thrown.');
        } catch (HttpException $e) {
            $this->assertEquals(403, $e->getStatusCode());
        }
    }

    public function test_tais_scenario_accessing_neezor_subdomain_resolves_to_her_org(): void
    {
        $neezorOrg = Organization::factory()->create([
            'slug' => 'neezor',
            'status' => 'active',
        ]);

        $taisOrg = Organization::factory()->create([
            'slug' => 'tais-lemes',
            'status' => 'active',
        ]);

        $tais = User::factory()->create([
            'current_organization_id' => $taisOrg->id,
        ]);
        $tais->organizations()->attach($taisOrg, ['role' => 'admin']);

        $request = Request::create('https://neezor.app.br/api/expense-categories', 'POST');
        $request->setUserResolver(fn () => $tais);

        TenantManager::clearCurrentTenant();
        $this->callMiddleware($request);

        $current = TenantManager::getCurrentTenant();
        $this->assertNotNull($current);
        $this->assertEquals($taisOrg->id, $current->id);
    }

    private function callMiddleware(Request $request)
    {
        $middleware = new TenantMiddleware;

        return $middleware->handle($request, fn ($req) => response()->json(['ok' => true]));
    }
}
