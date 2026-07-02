<?php

namespace Database\Factories;

use App\Models\BillingSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

class BillingSettingFactory extends Factory
{
    protected $model = BillingSetting::class;

    public function definition(): array
    {
        return [
            'sandbox' => true,
            'api_key' => '',
            'webhook_access_token' => '',
        ];
    }

    public function withApiKey(string $key): static
    {
        return $this->state(fn () => ['api_key' => $key]);
    }

    public function withSandbox(bool $sandbox): static
    {
        return $this->state(fn () => ['sandbox' => $sandbox]);
    }

    public function withWebhookAccessToken(string $token): static
    {
        return $this->state(fn () => ['webhook_access_token' => $token]);
    }
}
