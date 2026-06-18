<?php

namespace Tests\Unit\Models;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    public function test_is_super_admin_returns_true_when_flag_is_true()
    {
        $user = User::factory()->create(['is_super_admin' => true]);

        $this->assertTrue($user->isSuperAdmin());
    }

    public function test_is_super_admin_returns_false_when_flag_is_false()
    {
        $user = User::factory()->create(['is_super_admin' => false]);

        $this->assertFalse($user->isSuperAdmin());
    }

    public function test_is_super_admin_returns_false_by_default()
    {
        $user = User::factory()->create();

        $this->assertFalse($user->isSuperAdmin());
    }

    public function test_super_admin_factory_state_sets_flag()
    {
        $user = User::factory()->superAdmin()->create();

        $this->assertTrue($user->is_super_admin);
        $this->assertTrue($user->isSuperAdmin());
    }
}
