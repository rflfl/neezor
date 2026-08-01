<?php

namespace Database\Factories;

use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class OrganizationInvitationFactory extends Factory
{
    protected $model = OrganizationInvitation::class;

    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'role' => fake()->randomElement(['admin', 'attendant']),
            'invited_by' => User::factory(),
            'token_hash' => hash('sha256', Str::random(64)),
            'expires_at' => now()->addDays(7),
            'accepted_at' => null,
            'revoked_at' => null,
        ];
    }

    public function withToken(string $plaintextToken): self
    {
        return $this->state(fn () => ['token_hash' => hash('sha256', $plaintextToken)]);
    }

    public function expired(): self
    {
        return $this->state(fn () => ['expires_at' => now()->subDay()]);
    }

    public function accepted(): self
    {
        return $this->state(fn () => ['accepted_at' => now()]);
    }

    public function revoked(): self
    {
        return $this->state(fn () => ['revoked_at' => now()]);
    }
}
