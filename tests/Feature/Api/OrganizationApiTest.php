<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrganizationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_returns_current_organization_data(): void
    {
        $this->organization->update([
            'name' => 'Salão Teste',
            'cnpj' => '12.345.678/0001-90',
            'phone' => '(11) 99999-0000',
            'email' => 'contato@salao.com',
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->getJson('/api/organization');

        $response->assertOk()->assertJson([
            'name' => 'Salão Teste',
            'cnpj' => '12.345.678/0001-90',
            'phone' => '(11) 99999-0000',
            'email' => 'contato@salao.com',
        ]);
    }

    public function test_get_returns_public_booking_url(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->getJson('/api/organization');

        $response->assertOk()->assertJson([
            'booking_url' => route('public-booking.show', $this->organization->slug),
        ]);
    }

    public function test_admin_can_update_organization_data(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/organization', [
                'name' => 'Novo Nome',
                'cnpj' => '12345678000190',
                'phone' => '11999990000',
                'email' => 'novo@salao.com',
                'address_zip_code' => '01310100',
                'address_street' => 'Av. Paulista',
                'address_number' => '1000',
                'address_city' => 'São Paulo',
                'address_state' => 'SP',
            ]);

        $response->assertOk()->assertJson([
            'name' => 'Novo Nome',
            'email' => 'novo@salao.com',
            'address_city' => 'São Paulo',
        ]);

        $this->assertDatabaseHas('organizations', [
            'id' => TenantManager::getTenantId(),
            'name' => 'Novo Nome',
            'address_state' => 'SP',
        ]);
    }

    public function test_admin_can_upload_and_remove_logo(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $file = UploadedFile::fake()->image('logo.png');

        $response = $this->actingAs($user)->post('/api/organization', [
            'name' => $this->organization->name,
            'logo' => $file,
        ]);

        $response->assertOk();
        $organization = $this->organization->fresh();
        $this->assertNotNull($organization->logo_path);
        Storage::disk('public')->assertExists($organization->logo_path);

        $removeResponse = $this->actingAs($user)->post('/api/organization', [
            'name' => $this->organization->name,
            'remove_logo' => '1',
        ]);

        $removeResponse->assertOk()->assertJson(['logo_url' => null]);
        $this->assertNull($this->organization->fresh()->logo_path);
    }

    public function test_non_admin_gets_403(): void
    {
        $attendant = User::factory()->create();
        $this->organization->users()->updateExistingPivot($attendant->id, ['role' => 'attendant']);

        $response = $this->actingAs($attendant)
            ->postJson('/api/organization', ['name' => 'Outro Nome']);

        $response->assertForbidden();
    }

    public function test_name_is_required(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/organization', ['name' => '']);

        $response->assertUnprocessable()->assertJsonValidationErrors(['name']);
    }
}
