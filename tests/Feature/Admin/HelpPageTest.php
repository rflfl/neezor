<?php

namespace Tests\Feature\Admin;

use App\Models\User;

class HelpPageTest extends AdminTestCase
{
    public function test_help_page_returns_200_for_super_admin(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/help');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Help')
        );
    }

    public function test_help_page_returns_403_for_tenant_user(): void
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $response = $this->actingAs($tenantUser)
            ->withoutVite()
            ->get('/admin/help');

        $response->assertForbidden();
    }
}
