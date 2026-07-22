<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationLoyaltySettingsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_returns_current_settings(): void
    {
        $this->organization->update([
            'loyalty_enabled' => true,
            'loyalty_points_per_currency_unit' => 2.5,
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->getJson('/api/organization/loyalty-settings');

        $response->assertOk()->assertJson([
            'enabled' => true,
            'points_per_currency_unit' => 2.5,
        ]);
    }

    public function test_admin_can_update_settings(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->putJson('/api/organization/loyalty-settings', [
                'enabled' => true,
                'points_per_currency_unit' => 5,
            ]);

        $response->assertOk()->assertJson([
            'enabled' => true,
            'points_per_currency_unit' => 5,
        ]);

        $this->assertDatabaseHas('organizations', [
            'id' => TenantManager::getTenantId(),
            'loyalty_enabled' => true,
        ]);
    }

    public function test_non_admin_gets_403(): void
    {
        $organization = TenantManager::getCurrentTenant();
        $attendant = User::factory()->create();
        $organization->users()->updateExistingPivot($attendant->id, ['role' => 'attendant']);

        $response = $this->actingAs($attendant)
            ->putJson('/api/organization/loyalty-settings', [
                'enabled' => true,
                'points_per_currency_unit' => 5,
            ]);

        $response->assertForbidden();
    }

    public function test_invalid_ratio_returns_422(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->putJson('/api/organization/loyalty-settings', [
                'enabled' => true,
                'points_per_currency_unit' => 0,
            ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['points_per_currency_unit']);
    }
}
