<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Models\ConsentLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Features;
use Laravel\Jetstream\Jetstream;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::create(['key' => 'terms_version', 'value' => '1.0.0']);
        Config::create(['key' => 'policy_version', 'value' => '1.0.0']);
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_registration_screen_cannot_be_rendered_if_support_is_disabled(): void
    {
        if (Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is enabled.');
        }

        $response = $this->get('/register');

        $response->assertStatus(404);
    }

    public function test_new_users_can_register(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_registration_creates_two_consent_logs_with_correct_fields(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = \App\Models\User::where('email', 'test@example.com')->first();
        $this->assertNotNull($user);

        $this->assertDatabaseCount('consent_logs', 2);

        $termsLog = ConsentLog::where('user_id', $user->id)->where('consent_type', 'terms')->first();
        $policyLog = ConsentLog::where('user_id', $user->id)->where('consent_type', 'policy')->first();

        $this->assertNotNull($termsLog, 'Terms consent log should exist');
        $this->assertNotNull($policyLog, 'Policy consent log should exist');

        $this->assertEquals('1.0.0', $termsLog->version);
        $this->assertEquals('1.0.0', $policyLog->version);

        $this->assertNotNull($termsLog->ip_address);
        $this->assertNotNull($policyLog->ip_address);

        $this->assertNotNull($termsLog->user_agent);
        $this->assertNotNull($policyLog->user_agent);

        $this->assertNotNull($termsLog->accepted_at);
        $this->assertNotNull($policyLog->accepted_at);
    }

    public function test_consent_recording_failure_does_not_prevent_registration(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function ($message, $context) {
                return $message === 'consent_recording_failed_on_registration';
            });

        $this->post('/register', [
            'name' => 'Graceful User',
            'email' => 'graceful@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $this->assertAuthenticated();
    }
}
