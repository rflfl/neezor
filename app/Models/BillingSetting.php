<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class BillingSetting extends Model
{
    use HasFactory;

    protected $table = 'billing_settings';

    protected $fillable = [
        'api_key',
        'sandbox',
        'webhook_access_token',
    ];

    protected $casts = [
        'sandbox' => 'boolean',
    ];

    public function getApiKeyAttribute(): string
    {
        $value = $this->attributes['api_key_encrypted'] ?? '';

        return $value ? Crypt::decryptString($value) : '';
    }

    public function setApiKeyAttribute(?string $value): void
    {
        $this->attributes['api_key_encrypted'] = $value ? Crypt::encryptString($value) : '';
    }

    public function getWebhookAccessTokenAttribute(): string
    {
        $value = $this->attributes['webhook_access_token_encrypted'] ?? '';

        return $value ? Crypt::decryptString($value) : '';
    }

    public function setWebhookAccessTokenAttribute(?string $value): void
    {
        $this->attributes['webhook_access_token_encrypted'] = $value ? Crypt::encryptString($value) : '';
    }
}
