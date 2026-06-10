<?php

namespace Tests\Feature\Admin;

use App\Services\TenantManager;

class AdminTestCaseTest extends AdminTestCase
{
    public function test_super_admin_is_created_with_super_admin_flag(): void
    {
        $this->assertTrue($this->superAdmin->isSuperAdmin());
    }

    public function test_tenant_manager_is_cleared_after_set_up(): void
    {
        $this->assertNull(TenantManager::getCurrentTenant());
    }
}
