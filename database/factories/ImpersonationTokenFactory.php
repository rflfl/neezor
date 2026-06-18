<?php

namespace Database\Factories;

use App\Models\ImpersonationToken;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ImpersonationTokenFactory extends Factory
{
    protected $model = ImpersonationToken::class;

    public function definition(): array
    {
        return [
            'token_hash' => hash('sha256', Str::random(64)),
            'actor_id' => User::factory(),
            'target_user_id' => User::factory(),
            'organization_id' => Organization::factory(),
            'reason' => fake()->sentence(),
            'expires_at' => now()->addMinutes(15),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subMinutes(5),
        ]);
    }

    public function used(): static
    {
        return $this->state(fn (array $attributes) => [
            'used_at' => now(),
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes) => [
            'revoked_at' => now(),
        ]);
    }
}
