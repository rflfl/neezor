<?php

namespace Database\Factories;

use App\Models\AsaasWebhookEvent;
use App\Models\Organization;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

class AsaasWebhookEventFactory extends Factory
{
    protected $model = AsaasWebhookEvent::class;

    public function definition(): array
    {
        return [
            'asaas_event_id' => 'evt_'.$this->faker->unique()->bothify('??????????'),
            'event_type' => 'PAYMENT_RECEIVED',
            'payload' => [
                'event' => 'PAYMENT_RECEIVED',
                'id' => 'evt_test',
            ],
            'organization_id' => null,
            'subscription_id' => null,
            'processed_at' => null,
            'processing_error' => null,
        ];
    }

    public function forOrganization(Organization $organization): static
    {
        return $this->state(fn () => [
            'organization_id' => $organization->id,
        ]);
    }

    public function forSubscription(Subscription $subscription): static
    {
        return $this->state(fn () => [
            'organization_id' => $subscription->organization_id,
            'subscription_id' => $subscription->id,
        ]);
    }

    public function processed(): static
    {
        return $this->state(fn () => [
            'processed_at' => now(),
        ]);
    }

    public function withError(string $message): static
    {
        return $this->state(fn () => [
            'processing_error' => $message,
        ]);
    }
}
