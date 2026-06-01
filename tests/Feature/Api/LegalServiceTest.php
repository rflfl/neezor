<?php

namespace Tests\Feature\Api;

use App\Models\Config;
use App\Models\ConsentLog;
use App\Models\User;
use App\Services\ConfigService;
use App\Services\LegalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::create(['key' => 'terms_version', 'value' => '1.0.0']);
        Config::create(['key' => 'policy_version', 'value' => '1.0.0']);
    }

    public function test_config_service_get_returns_stored_value_for_existing_key()
    {
        $this->assertEquals('1.0.0', ConfigService::get('terms_version'));
    }

    public function test_config_service_get_returns_null_for_nonexisting_key()
    {
        $this->assertNull(ConfigService::get('nonexistent_key'));
    }

    public function test_config_service_set_stores_and_persists_value()
    {
        ConfigService::set('terms_version', '2.0.0');
        $this->assertEquals('2.0.0', Config::where('key', 'terms_version')->first()->value);
    }

    public function test_config_service_current_terms_version_returns_seeded_value()
    {
        $this->assertEquals('1.0.0', ConfigService::currentTermsVersion());
    }

    public function test_config_service_current_policy_version_returns_seeded_value()
    {
        $this->assertEquals('1.0.0', ConfigService::currentPolicyVersion());
    }

    public function test_consent_seeder_seeds_terms_and_policy_versions_via_first_or_create()
    {
        Config::query()->delete();
        $this->artisan('db:seed', ['--class' => 'Database\Seeders\ConsentSeeder']);
        $this->assertEquals('1.0.0', ConfigService::get('terms_version'));
        $this->assertEquals('1.0.0', ConfigService::get('policy_version'));
    }

    public function test_consent_seeder_does_not_overwrite_existing_values()
    {
        Config::where('key', 'terms_version')->update(['value' => '3.0.0']);
        $this->artisan('db:seed', ['--class' => 'Database\Seeders\ConsentSeeder']);
        $this->assertEquals('3.0.0', ConfigService::get('terms_version'));
    }

    public function test_legal_service_latest_consent_returns_most_recent_for_user_and_type()
    {
        $user = User::factory()->create();

        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '1.0.0',
            'accepted_at' => now()->subHour(),
        ]);

        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '2.0.0',
            'accepted_at' => now(),
        ]);

        $latest = LegalService::latestConsent($user, 'terms');
        $this->assertNotNull($latest);
        $this->assertEquals('2.0.0', $latest->version);
    }

    public function test_legal_service_latest_consent_returns_null_when_no_consent_exists()
    {
        $user = User::factory()->create();
        $this->assertNull(LegalService::latestConsent($user, 'terms'));
    }

    public function test_legal_service_user_needs_reconsent_returns_false_when_user_has_current_version()
    {
        $user = User::factory()->create();

        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '1.0.0',
            'accepted_at' => now(),
        ]);

        $this->assertFalse(LegalService::userNeedsReconsent($user));
    }

    public function test_legal_service_user_needs_reconsent_returns_true_when_user_has_no_consent_record()
    {
        $user = User::factory()->create();
        $this->assertTrue(LegalService::userNeedsReconsent($user));
    }

    public function test_legal_service_user_needs_reconsent_returns_true_when_user_has_outdated_version()
    {
        $user = User::factory()->create();

        ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '0.9.0',
            'accepted_at' => now()->subMonth(),
        ]);

        $this->assertTrue(LegalService::userNeedsReconsent($user));
    }

    public function test_legal_service_record_consent_creates_two_entries_for_terms_and_policy()
    {
        $user = User::factory()->create();

        $request = tap(request(), function ($req) {
            $req->headers->set('user-agent', 'Test Agent');
        });

        LegalService::recordConsent($user, null, $request);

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

    public function test_consent_log_belongs_to_user()
    {
        $user = User::factory()->create();
        $log = ConsentLog::create([
            'user_id' => $user->id,
            'consent_type' => 'terms',
            'version' => '1.0.0',
            'accepted_at' => now(),
        ]);
        $this->assertEquals($user->id, $log->user->id);
    }
}
