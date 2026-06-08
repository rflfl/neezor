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
            'salon_name' => 'Salão Teste',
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
            'salon_name' => 'Salão Teste',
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
            'salon_name' => 'Salão Graceful',
            'email' => 'graceful@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $this->assertAuthenticated();
    }

    public function test_registration_creates_organization_and_attaches_user_as_admin(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $this->post('/register', [
            'name' => 'Dono do Salão',
            'salon_name' => 'Salão da Esquina',
            'email' => 'dono@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $user = \App\Models\User::where('email', 'dono@example.com')->first();
        $this->assertNotNull($user);

        $this->assertNotNull($user->current_organization_id, 'User must have a current_organization_id after registration');

        $org = \App\Models\Organization::find($user->current_organization_id);
        $this->assertNotNull($org, 'Organization must exist');
        $this->assertEquals('Salão da Esquina', $org->name);
        $this->assertEquals('salao-da-esquina', $org->slug);
        $this->assertEquals('active', $org->status);
        $this->assertEquals('trial', $org->plan);

        $this->assertTrue($user->organizations()->where('organizations.id', $org->id)->exists());
        $this->assertEquals('admin', $user->organizations()->where('organizations.id', $org->id)->first()->pivot->role);
    }

    public function test_registration_generates_unique_slug_when_name_collides(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        \App\Models\Organization::create([
            'name' => 'Salão Repetido',
            'slug' => 'salao-repetido',
            'status' => 'active',
            'plan' => 'trial',
        ]);

        $this->post('/register', [
            'name' => 'Outro Dono',
            'salon_name' => 'Salão Repetido',
            'email' => 'outro@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $user = \App\Models\User::where('email', 'outro@example.com')->first();
        $this->assertNotNull($user);

        $org = \App\Models\Organization::find($user->current_organization_id);
        $this->assertEquals('salao-repetido-1', $org->slug);
    }

    public function test_registration_fails_without_salon_name(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'Sem Salão',
            'email' => 'semsalao@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $response->assertSessionHasErrors('salon_name');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'semsalao@example.com']);
    }

    public function test_registration_seeds_default_expense_categories_for_new_tenant(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $this->post('/register', [
            'name' => 'Novo Dono',
            'salon_name' => 'Salão Com Categorias',
            'email' => 'com-categorias@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $user = \App\Models\User::where('email', 'com-categorias@example.com')->first();
        $this->assertNotNull($user);

        $org = \App\Models\Organization::find($user->current_organization_id);
        $this->assertNotNull($org);

        foreach (\App\Models\ExpenseCategory::DEFAULTS as $name) {
            $this->assertDatabaseHas('expense_categories', [
                'organization_id' => $org->id,
                'name' => $name,
            ]);
        }

        $this->assertEquals(count(\App\Models\ExpenseCategory::DEFAULTS), \App\Models\ExpenseCategory::where('organization_id', $org->id)->count());
    }
}
