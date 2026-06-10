<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class AdminTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        TenantManager::clearCurrentTenant();
        $this->superAdmin = User::factory()->create(['is_super_admin' => true]);
    }
}
