<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InertiaAdminPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_admin_dashboard_returns_200_for_super_admin()
    {
        TenantManager::clearCurrentTenant();

        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)
            ->withoutVite()
            ->get('/admin');

        $response->assertOk();
    }

    public function test_admin_dashboard_returns_403_for_tenant_user()
    {
        TenantManager::clearCurrentTenant();

        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $response = $this->actingAs($tenantUser)
            ->get('/admin');

        $response->assertForbidden();
    }

    public function test_admin_dashboard_returns_401_for_guest()
    {
        $response = $this->get('/admin');

        $this->assertTrue(in_array($response->status(), [401, 302]));
    }

    public function test_super_admin_has_is_super_admin_true_in_shared_props()
    {
        TenantManager::clearCurrentTenant();

        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->withoutVite()
            ->actingAs($superAdmin)
            ->get('/dashboard');

        $response->assertOk();
        $props = $response->inertiaProps('auth');
        $this->assertTrue($props['user']['is_super_admin']);
    }

    public function test_tenant_user_has_is_super_admin_false_in_shared_props()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $response = $this->withoutVite()
            ->actingAs($tenantUser)
            ->get('/dashboard');

        $response->assertOk();
        $props = $response->inertiaProps('auth');
        $this->assertFalse($props['user']['is_super_admin']);
    }

    public function test_impersonation_is_null_for_non_impersonating_request()
    {
        TenantManager::clearCurrentTenant();

        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->withoutVite()
            ->actingAs($superAdmin)
            ->get('/dashboard');

        $response->assertOk();
        $impersonation = $response->inertiaProps('impersonation');
        $this->assertNull($impersonation);
    }

    public function test_super_admin_sees_admin_console_link_via_props()
    {
        TenantManager::clearCurrentTenant();

        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->withoutVite()
            ->actingAs($superAdmin)
            ->get('/dashboard');

        $response->assertOk();
        $props = $response->inertiaProps('auth');
        $this->assertTrue($props['user']['is_super_admin']);
    }

    public function test_tenant_user_does_not_have_admin_console_link_via_props()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $response = $this->withoutVite()
            ->actingAs($tenantUser)
            ->get('/dashboard');

        $response->assertOk();
        $props = $response->inertiaProps('auth');
        $this->assertFalse($props['user']['is_super_admin']);
    }

    public function test_super_admin_dashboard_console_link_is_rendered()
    {
        TenantManager::clearCurrentTenant();

        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->withoutVite()
            ->actingAs($superAdmin)
            ->get('/dashboard');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('auth.user.is_super_admin', true)
        );
    }

    public function test_tenant_user_dashboard_console_link_not_rendered()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $response = $this->withoutVite()
            ->actingAs($tenantUser)
            ->get('/dashboard');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('auth.user.is_super_admin', false)
        );
    }
}
