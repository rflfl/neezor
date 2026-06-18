<?php

namespace Tests\Feature\Admin;

use App\Models\Organization;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackToAppLinkHidingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_layout_hides_back_to_app_link_when_impersonating(): void
    {
        TenantManager::clearCurrentTenant();

        $superAdmin = User::factory()->superAdmin()->create();
        $target = User::factory()->create();
        $org = Organization::factory()->create();
        $target->organizations()->attach($org, ['role' => 'attendant']);

        $layout = file_get_contents(base_path('resources/js/Layouts/AdminLayout.vue'));

        $this->assertNotFalse($layout);
        $this->assertStringContainsString(
            'v-if="!page.props.impersonation"',
            $layout,
            'AdminLayout.vue must guard the "Back to App" link with v-if to prevent bypassing impersonation exit.'
        );
    }
}
