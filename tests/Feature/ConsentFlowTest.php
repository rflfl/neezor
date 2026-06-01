<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Models\ConsentLog;
use App\Models\User;
use App\Services\LegalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsentFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::create(['key' => 'terms_version', 'value' => '1.0.0']);
        Config::create(['key' => 'policy_version', 'value' => '1.0.0']);
    }

    public function test_reconsent_endpoint_creates_two_consent_logs_with_current_version(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->postJson('/api/consent/reconsent');

        $response->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseCount('consent_logs', 2);
        $this->assertDatabaseHas('consent_logs', [
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '1.0.0',
        ]);
        $this->assertDatabaseHas('consent_logs', [
            'user_id' => $user->id,
            'consent_type' => 'policy',
            'version' => '1.0.0',
        ]);
    }

    public function test_reconsent_endpoint_returns_unauthorized_when_not_authenticated(): void
    {
        $response = $this->postJson('/api/consent/reconsent');
        $response->assertStatus(401);
    }

    public function test_reconsent_endpoint_records_ip_address_and_user_agent(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/consent/reconsent', [], [
            'User-Agent' => 'Laravel Test Agent',
        ]);

        $termsLog = ConsentLog::where('user_id', $user->id)
            ->where('consent_type', 'terms')
            ->first();

        $this->assertNotNull($termsLog->ip_address);
        $this->assertEquals('Laravel Test Agent', $termsLog->user_agent);
    }

    public function test_user_without_consent_has_needs_reconsent_true(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->assertTrue(LegalService::userNeedsReconsent($user));
    }

    public function test_user_with_current_consent_has_needs_reconsent_false(): void
    {
        $user = User::factory()->create();
        LegalService::recordConsent($user, null, request());

        $this->assertFalse(LegalService::userNeedsReconsent($user));
    }

    public function test_reconsent_clears_needs_reconsent_flag(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->assertTrue(LegalService::userNeedsReconsent($user));

        $this->postJson('/api/consent/reconsent');

        $this->assertFalse(LegalService::userNeedsReconsent($user));
    }

    public function test_middleware_allows_user_without_consent_for_web(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->withoutVite()->get('/dashboard');

        $response->assertOk();
        $props = $response->inertiaProps('auth');
        $this->assertTrue($props['user']['needs_reconsent']);
    }

    public function test_middleware_blocks_user_with_outdated_consent_after_deadline(): void
    {
        $user = User::factory()->create();
        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '0.9.0',
            'accepted_at' => now()->subDays(10),
        ]);
        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'policy',
            'version' => '0.9.0',
            'accepted_at' => now()->subDays(10),
        ]);
        $this->actingAs($user);

        $response = $this->get('/dashboard');

        $response->assertRedirect('/consent-required');
    }

    public function test_middleware_allows_user_with_current_consent(): void
    {
        $user = User::factory()->create();
        LegalService::recordConsent($user, null, request());
        $this->actingAs($user);

        $response = $this->withoutVite()->get('/dashboard');

        $response->assertOk();
        $props = $response->inertiaProps('auth');
        $this->assertFalse($props['user']['needs_reconsent']);
    }

    public function test_middleware_allows_user_during_grace_period(): void
    {
        $user = User::factory()->create();
        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '0.9.0',
            'accepted_at' => now()->subDays(3),
        ]);
        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'policy',
            'version' => '0.9.0',
            'accepted_at' => now()->subDays(3),
        ]);
        $this->actingAs($user);

        $response = $this->withoutVite()->get('/dashboard');

        $response->assertOk();
        $props = $response->inertiaProps('auth');
        $this->assertTrue($props['user']['needs_reconsent']);
        $this->assertNotNull($props['user']['reconsent_deadline']);
    }

    public function test_consent_required_page_renders_with_inertia_component(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->withoutVite()->get('/consent-required');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('ConsentRequired')
            ->has('auth')
        );
    }

    public function test_consent_required_page_is_accessible_when_blocked(): void
    {
        $user = User::factory()->create();
        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '0.9.0',
            'accepted_at' => now()->subDays(10),
        ]);
        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'policy',
            'version' => '0.9.0',
            'accepted_at' => now()->subDays(10),
        ]);
        $this->actingAs($user);

        $response = $this->withoutVite()->get('/consent-required');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('ConsentRequired')
            ->has('auth')
        );
    }

    public function test_reconsent_endpoint_increments_version_on_subsequent_calls(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/consent/reconsent');
        Config::where('key', 'terms_version')->update(['value' => '2.0.0']);
        Config::where('key', 'policy_version')->update(['value' => '2.0.0']);

        $this->assertTrue(LegalService::userNeedsReconsent($user));

        $this->postJson('/api/consent/reconsent');

        $termsLogs = ConsentLog::where('user_id', $user->id)
            ->where('consent_type', 'terms')
            ->orderBy('accepted_at', 'desc')
            ->get();

        $this->assertCount(2, $termsLogs);
        $this->assertEquals('2.0.0', $termsLogs->first()->version);
    }

    public function test_middleware_returns_json_403_when_api_request_and_blocked(): void
    {
        $user = User::factory()->create();
        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '0.9.0',
            'accepted_at' => now()->subDays(10),
        ]);
        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'policy',
            'version' => '0.9.0',
            'accepted_at' => now()->subDays(10),
        ]);
        $this->actingAs($user);

        $response = $this->getJson('/api/dashboard');

        $response->assertStatus(403)
            ->assertJson(['message' => 'Consent required']);
    }
}
