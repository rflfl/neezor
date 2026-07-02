<?php

namespace Tests\Unit\Models;

use App\Models\BillingSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_key_is_encrypted_on_write_and_decrypted_on_read(): void
    {
        $setting = BillingSetting::find(1);
        $setting->update(['api_key' => 'sk_test_abc123']);

        $setting->refresh();
        $this->assertSame('sk_test_abc123', $setting->api_key);

        $raw = $setting->getRawOriginal('api_key_encrypted');
        $this->assertNotSame('sk_test_abc123', $raw);
    }

    public function test_webhook_access_token_is_encrypted_on_write_and_decrypted_on_read(): void
    {
        $setting = BillingSetting::find(1);
        $setting->update(['webhook_access_token' => 'whsec_test_token']);

        $setting->refresh();
        $this->assertSame('whsec_test_token', $setting->webhook_access_token);
    }

    public function test_empty_api_key_round_trips_to_empty_string(): void
    {
        $setting = BillingSetting::find(1);
        $setting->update(['api_key' => 'some_key']);

        $setting->update(['api_key' => '']);

        $setting->refresh();
        $this->assertSame('', $setting->api_key);
    }

    public function test_sandbox_is_cast_to_boolean(): void
    {
        $setting = BillingSetting::find(1);
        $setting->update(['sandbox' => false]);

        $this->assertFalse($setting->sandbox);
        $this->assertTrue($setting->sandbox === false);
    }

    public function test_placeholder_row_exists_after_migration(): void
    {
        $setting = BillingSetting::find(1);

        $this->assertNotNull($setting);
        $this->assertSame('', $setting->api_key);
        $this->assertTrue($setting->sandbox);
        $this->assertSame('', $setting->webhook_access_token);
    }
}
