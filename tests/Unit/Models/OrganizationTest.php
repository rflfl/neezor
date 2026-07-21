<?php

namespace Tests\Unit\Models;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_loyalty_settings_default_when_not_provided(): void
    {
        $organization = Organization::factory()->create();
        $organization->refresh();

        $this->assertFalse($organization->loyalty_enabled);
        $this->assertEquals('1.00', $organization->loyalty_points_per_currency_unit);
    }

    public function test_loyalty_settings_persist_and_cast_when_explicitly_set(): void
    {
        $organization = Organization::factory()->create([
            'loyalty_enabled' => true,
            'loyalty_points_per_currency_unit' => 2.5,
        ]);

        $organization->refresh();

        $this->assertTrue($organization->loyalty_enabled);
        $this->assertEquals('2.50', $organization->loyalty_points_per_currency_unit);
    }
}
