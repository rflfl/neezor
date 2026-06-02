<?php

namespace Tests\Feature\Api;

use App\Http\Middleware\EnsureReconsentMiddleware;
use App\Models\Config;
use App\Models\ConsentLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HandleInertiaRequestsReconsentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::create(['key' => 'terms_version', 'value' => '1.0.0']);
        Config::create(['key' => 'policy_version', 'value' => '1.0.0']);
    }

    public function test_authenticated_user_with_current_consent_gets_needs_reconsent_false(): void
    {
        $user = User::factory()->create();

        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '1.0.0',
            'accepted_at' => now(),
        ]);
        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'policy',
            'version' => '1.0.0',
            'accepted_at' => now(),
        ]);

        $response = $this->withoutMiddleware(EnsureReconsentMiddleware::class)
            ->withoutVite()
            ->actingAs($user)
            ->get('/dashboard');

        $response->assertStatus(200);
        $props = $response->inertiaProps('auth');
        $this->assertArrayHasKey('user', $props);
        $this->assertNotNull($props['user']);
        $this->assertFalse($props['user']['needs_reconsent']);
        $this->assertNull($props['user']['reconsent_deadline']);
    }

    public function test_authenticated_user_with_no_consent_record_gets_needs_reconsent_true(): void
    {
        $user = User::factory()->create();

        $response = $this->withoutMiddleware(EnsureReconsentMiddleware::class)
            ->withoutVite()
            ->actingAs($user)
            ->get('/dashboard');

        $response->assertStatus(200);
        $props = $response->inertiaProps('auth');
        $this->assertTrue($props['user']['needs_reconsent']);
    }

    public function test_authenticated_user_with_outdated_consent_gets_needs_reconsent_true(): void
    {
        $user = User::factory()->create();

        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '0.9.0',
            'accepted_at' => now()->subMonth(),
        ]);
        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'policy',
            'version' => '0.9.0',
            'accepted_at' => now()->subMonth(),
        ]);

        $response = $this->withoutMiddleware(EnsureReconsentMiddleware::class)
            ->withoutVite()
            ->actingAs($user)
            ->get('/dashboard');

        $response->assertStatus(200);
        $props = $response->inertiaProps('auth');
        $this->assertTrue($props['user']['needs_reconsent']);
    }

    public function test_unauthenticated_user_gets_null_auth_user_without_errors(): void
    {
        $response = $this->withoutMiddleware(EnsureReconsentMiddleware::class)
            ->withoutVite()
            ->get('/');

        $response->assertStatus(200);
        $props = $response->inertiaProps('auth');
        $this->assertArrayHasKey('user', $props);
        $this->assertNull($props['user']);
    }

    public function test_existing_auth_user_fields_are_still_present(): void
    {
        $user = User::factory()->create();

        $response = $this->withoutMiddleware(EnsureReconsentMiddleware::class)
            ->withoutVite()
            ->actingAs($user)
            ->get('/dashboard');

        $response->assertStatus(200);
        $props = $response->inertiaProps('auth');
        $authUser = $props['user'];
        $this->assertArrayHasKey('id', $authUser);
        $this->assertArrayHasKey('name', $authUser);
        $this->assertArrayHasKey('email', $authUser);
        $this->assertEquals($user->id, $authUser['id']);
        $this->assertEquals($user->name, $authUser['name']);
        $this->assertEquals($user->email, $authUser['email']);
    }

    public function test_reconsent_deadline_is_null_when_no_reconsent_is_needed(): void
    {
        $user = User::factory()->create();

        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '1.0.0',
            'accepted_at' => now(),
        ]);
        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'policy',
            'version' => '1.0.0',
            'accepted_at' => now(),
        ]);

        $response = $this->withoutMiddleware(EnsureReconsentMiddleware::class)
            ->withoutVite()
            ->actingAs($user)
            ->get('/dashboard');

        $response->assertStatus(200);
        $props = $response->inertiaProps('auth');
        $this->assertNull($props['user']['reconsent_deadline']);
    }

    public function test_reconsent_deadline_is_iso8601_string_when_reconsent_is_needed(): void
    {
        $user = User::factory()->create();

        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '0.9.0',
            'accepted_at' => now()->subDays(3),
        ]);

        $response = $this->withoutMiddleware(EnsureReconsentMiddleware::class)
            ->withoutVite()
            ->actingAs($user)
            ->get('/dashboard');

        $response->assertStatus(200);
        $props = $response->inertiaProps('auth');
        $deadline = $props['user']['reconsent_deadline'];
        $this->assertNotNull($deadline);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}/', $deadline);
    }
}
