<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\BillingSetting;
use App\Models\Organization;
use App\Models\User;
use App\Services\Asaas\AsaasClient;
use App\Services\Billing\BillingSettingsRepository;
use Mockery;
use RuntimeException;

class BillingSettingsControllerTest extends AdminTestCase
{
    public function test_index_renders_for_super_admin(): void
    {
        $this->settings()->save();

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/settings');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Billing/Settings/Index')
            ->where('settings.sandbox', true)
            ->where('settings.has_api_key', false)
            ->where('settings.has_webhook_access_token', false),
        );
    }

    public function test_index_returns_403_for_non_super_admin(): void
    {
        $user = User::factory()->create(['is_super_admin' => false]);

        $response = $this->actingAs($user)->get('/admin/billing/settings');

        $response->assertForbidden();
    }

    public function test_update_persists_api_key_and_writes_audit(): void
    {
        $setting = $this->settings();

        $response = $this->actingAs($this->superAdmin)
            ->put('/admin/billing/settings', [
                'api_key' => 'new-api-key-123',
                'sandbox' => true,
                'webhook_access_token' => '',
            ]);

        $response->assertRedirect();

        $setting->refresh();
        $this->assertSame('new-api-key-123', $setting->api_key);

        $log = AuditLog::where('action', 'billing_settings.updated')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame(['api_key'], $log->metadata['fields_changed']);
    }

    public function test_update_persists_webhook_access_token_and_invalidates_cache(): void
    {
        $setting = $this->settings();
        $repo = app(BillingSettingsRepository::class);

        $repo->get();
        $this->assertNotNull(cache()->get('billing_settings.singleton'));

        $this->actingAs($this->superAdmin)
            ->put('/admin/billing/settings', [
                'api_key' => '',
                'sandbox' => true,
                'webhook_access_token' => 'new-token-xyz',
            ])
            ->assertRedirect();

        $this->assertNull(cache()->get('billing_settings.singleton'));
        $this->assertNull(cache()->get('asaas.webhook_access_token'));

        $setting->refresh();
        $this->assertSame('new-token-xyz', $setting->webhook_access_token);
    }

    public function test_update_does_not_write_audit_when_no_fields_changed(): void
    {
        $this->settings();

        $before = AuditLog::where('action', 'billing_settings.updated')->count();

        $this->actingAs($this->superAdmin)
            ->put('/admin/billing/settings', [
                'api_key' => '',
                'sandbox' => true,
                'webhook_access_token' => '',
            ])
            ->assertRedirect();

        $after = AuditLog::where('action', 'billing_settings.updated')->count();
        $this->assertSame($before, $after);
    }

    public function test_test_connection_returns_ok_when_client_succeeds(): void
    {
        $this->settings();

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldReceive('testConnection')->once()->andReturnNull();
        $this->app->instance(AsaasClient::class, $client);

        $response = $this->actingAs($this->superAdmin)
            ->postJson('/admin/billing/settings/test-connection');

        $response->assertOk();
        $response->assertJson(['ok' => true, 'message' => 'Conexão OK']);

        $log = AuditLog::where('action', 'billing_settings.connection_tested')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertTrue($log->metadata['ok']);
    }

    public function test_test_connection_returns_error_message_when_client_throws(): void
    {
        $this->settings();

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldReceive('testConnection')
            ->once()
            ->andThrow(new RuntimeException('Invalid API key'));
        $this->app->instance(AsaasClient::class, $client);

        $response = $this->actingAs($this->superAdmin)
            ->postJson('/admin/billing/settings/test-connection');

        $response->assertOk();
        $response->assertJson(['ok' => false, 'message' => 'Invalid API key']);

        $log = AuditLog::where('action', 'billing_settings.connection_tested')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertFalse($log->metadata['ok']);
    }

    public function test_test_connection_returns_403_for_non_super_admin(): void
    {
        $this->settings();

        $user = User::factory()->create(['is_super_admin' => false]);

        $response = $this->actingAs($user)
            ->postJson('/admin/billing/settings/test-connection');

        $response->assertForbidden();
    }

    private function settings(): BillingSetting
    {
        $org = Organization::factory()->create();

        return BillingSetting::query()->updateOrCreate(
            ['id' => 1],
            [
                'sandbox' => true,
                'api_key_encrypted' => '',
                'webhook_access_token_encrypted' => '',
                'updated_by_user_id' => null,
            ],
        );
    }
}
