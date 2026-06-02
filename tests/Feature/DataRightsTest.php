<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataRightsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::create(['key' => 'terms_version', 'value' => '1.0.0']);
        Config::create(['key' => 'policy_version', 'value' => '1.0.0']);
    }

    public function test_my_data_returns_json_with_user_profile_fields(): void
    {
        $user = User::factory()->create([
            'name' => 'Maria Silva',
            'email' => 'maria@example.com',
            'phone' => '11999998888',
            'document' => '12345678900',
        ]);
        $this->actingAs($user);

        $response = $this->getJson('/api/my-data');

        $response->assertOk()
            ->assertJsonStructure([
                'user' => [
                    'id',
                    'name',
                    'email',
                    'phone',
                    'document',
                    'created_at',
                ],
            ])
            ->assertJsonPath('user.name', 'Maria Silva')
            ->assertJsonPath('user.email', 'maria@example.com')
            ->assertJsonPath('user.phone', '11999998888')
            ->assertJsonPath('user.document', '12345678900');
    }

    public function test_my_data_returns_organization_membership(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->getJson('/api/my-data');

        $response->assertOk()
            ->assertJsonStructure([
                'organization_membership' => [
                    'organization_id',
                    'organization_name',
                    'role',
                    'joined_at',
                ],
            ]);
    }

    public function test_my_data_requires_authentication(): void
    {
        $response = $this->getJson('/api/my-data');
        $response->assertStatus(401);
    }

    public function test_my_data_export_returns_json_file(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->post('/api/my-data/export?format=json');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=utf-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="meus-dados-neezor.json"');

        $json = $response->json();
        $this->assertArrayHasKey('user', $json);
        $this->assertArrayHasKey('organization_membership', $json);
        $this->assertArrayHasKey('exported_at', $json);
    }

    public function test_my_data_export_returns_csv_file(): void
    {
        $user = User::factory()->create([
            'name' => 'Joao Santos',
            'email' => 'joao@example.com',
            'phone' => '21988887777',
            'document' => '98765432100',
        ]);
        $this->actingAs($user);

        $response = $this->post('/api/my-data/export?format=csv');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=utf-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="meus-dados-neezor.csv"');

        $content = $response->getContent();
        $this->assertStringContainsString('campo,valor', $content);
        $this->assertStringContainsString('user_name,Joao Santos', $content);
        $this->assertStringContainsString('user_email,joao@example.com', $content);
    }

    public function test_my_data_update_modifies_user_fields(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'phone' => null,
            'document' => null,
        ]);
        $this->actingAs($user);

        $response = $this->putJson('/api/my-data', [
            'name' => 'Novo Nome',
            'phone' => '31999990000',
            'document' => '11223344556',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.name', 'Novo Nome')
            ->assertJsonPath('user.phone', '31999990000')
            ->assertJsonPath('user.document', '11223344556');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Novo Nome',
            'phone' => '31999990000',
            'document' => '11223344556',
        ]);
    }

    public function test_my_data_update_requires_name(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->putJson('/api/my-data', [
            'phone' => '31999990000',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_my_data_update_returns_422_for_invalid_email(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->putJson('/api/my-data', [
            'name' => 'Test User',
            'email' => 'not-an-email',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_my_data_update_allows_same_email(): void
    {
        $user = User::factory()->create(['email' => 'same@example.com']);

        $response = $this->actingAs($user)->putJson('/api/my-data', [
            'name' => 'Same User',
            'email' => 'same@example.com',
        ]);

        $response->assertOk();
    }

    public function test_my_data_update_requires_authentication(): void
    {
        $response = $this->putJson('/api/my-data', [
            'name' => 'Test',
        ]);
        $response->assertStatus(401);
    }

    public function test_my_data_export_requires_authentication(): void
    {
        $response = $this->postJson('/api/my-data/export');
        $response->assertStatus(401);
    }
}
