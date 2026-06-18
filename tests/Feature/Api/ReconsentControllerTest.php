<?php

namespace Tests\Feature\Api;

use App\Models\Config;
use App\Models\ConsentLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReconsentControllerTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Config::create(['key' => 'terms_version', 'value' => '1.0.0']);
        Config::create(['key' => 'policy_version', 'value' => '1.0.0']);
        $this->user = User::factory()->create();
    }

    public function test_authenticated_user_creates_two_consent_logs_entries()
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/consent/reconsent');

        $response->assertOk();
        $this->assertDatabaseCount('consent_logs', 2);
    }

    public function test_authenticated_user_returns_success_true()
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/consent/reconsent');

        $response->assertOk()
            ->assertJson(['success' => true]);
    }

    public function test_unauthenticated_request_returns_401()
    {
        $response = $this->postJson('/api/consent/reconsent');

        $response->assertStatus(401);
    }

    public function test_consent_logs_have_correct_current_version()
    {
        $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/consent/reconsent');

        $termsLog = ConsentLog::where('user_id', $this->user->id)
            ->where('consent_type', 'terms')
            ->first();
        $policyLog = ConsentLog::where('user_id', $this->user->id)
            ->where('consent_type', 'policy')
            ->first();

        $this->assertNotNull($termsLog);
        $this->assertNotNull($policyLog);
        $this->assertEquals('1.0.0', $termsLog->version);
        $this->assertEquals('1.0.0', $policyLog->version);
    }

    public function test_consent_logs_have_non_null_ip_address_and_user_agent()
    {
        $this->actingAs($this->user, 'sanctum')
            ->withHeaders(['User-Agent' => 'Laravel Test Agent'])
            ->postJson('/api/consent/reconsent');

        $logs = ConsentLog::where('user_id', $this->user->id)->get();

        $this->assertCount(2, $logs);
        $logs->each(function ($log) {
            $this->assertNotNull($log->ip_address);
            $this->assertNotNull($log->user_agent);
            $this->assertNotEmpty($log->ip_address);
            $this->assertNotEmpty($log->user_agent);
        });
    }

    public function test_creates_both_terms_and_policy_consent_logs()
    {
        $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/consent/reconsent');

        $this->assertDatabaseHas('consent_logs', [
            'user_id' => $this->user->id,
            'consent_type' => 'terms',
        ]);
        $this->assertDatabaseHas('consent_logs', [
            'user_id' => $this->user->id,
            'consent_type' => 'policy',
        ]);
    }
}
