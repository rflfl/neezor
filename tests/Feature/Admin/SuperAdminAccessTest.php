<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\TenantManager;

class SuperAdminAccessTest extends AdminTestCase
{
    public function test_admin_placeholder_returns_200_for_super_admin()
    {
        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin');

        $response->assertOk();
    }

    public function test_admin_placeholder_returns_403_for_tenant_user()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $response = $this->actingAs($tenantUser)
            ->get('/admin');

        $response->assertForbidden();
    }

    public function test_admin_placeholder_returns_401_for_guest()
    {
        $response = $this->get('/admin');

        $this->assertTrue(in_array($response->status(), [401, 302]));
    }

    public function test_api_admin_placeholder_returns_200_for_super_admin()
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/admin');

        $response->assertOk();
    }

    public function test_api_admin_placeholder_returns_403_for_tenant_user()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $response = $this->actingAs($tenantUser)
            ->getJson('/api/admin');

        $response->assertForbidden();
    }

    public function test_api_admin_placeholder_returns_401_for_guest()
    {
        $response = $this->getJson('/api/admin');

        $response->assertUnauthorized();
    }

    public function test_tenant_manager_is_cleared_after_super_admin_request()
    {
        TenantManager::setCurrentTenant($this->organization);

        $this->actingAs($this->superAdmin)->get('/admin');

        $this->assertNull(TenantManager::getCurrentTenant());
    }

    public function test_tenant_manager_remains_set_after_tenant_user_request()
    {
        TenantManager::setCurrentTenant($this->organization);

        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($tenantUser)->get('/admin');

        $this->assertNotNull(TenantManager::getCurrentTenant());
    }
}
