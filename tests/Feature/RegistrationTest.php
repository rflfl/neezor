<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Config;
use App\Models\ConsentLog;
use App\Models\ExpenseCategory;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
        $this->seed(PlanSeeder::class);
        Config::create(['key' => 'terms_version', 'value' => '1.0.0']);
        Config::create(['key' => 'policy_version', 'value' => '1.0.0']);
    }

    private function safeFormRenderedAt(): int
    {
        return (int) round(microtime(true) * 1000) - 3000;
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
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_registration_fails_when_honeypot_field_is_filled(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'Bot User',
            'salon_name' => 'Salão Bot',
            'email' => 'bot@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
            'website' => 'http://spam.example.com',
        ]);

        $response->assertSessionHasErrors('website');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'bot@example.com']);
    }

    public function test_registration_fails_when_submitted_too_fast(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'Fast Bot',
            'salon_name' => 'Salão Fast',
            'email' => 'fastbot@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => (int) round(microtime(true) * 1000),
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'fastbot@example.com']);
    }

    public function test_registration_fails_when_form_rendered_at_is_missing(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'No Timestamp',
            'salon_name' => 'Salão Sem Timestamp',
            'email' => 'notimestamp@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'notimestamp@example.com']);
    }

    public function test_registration_is_rate_limited_per_ip(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        for ($i = 0; $i < 3; $i++) {
            $this->post('/register', [
                'name' => "User {$i}",
                'salon_name' => "Salão {$i}",
                'email' => "user{$i}@example.com",
                'password' => 'password',
                'password_confirmation' => 'password',
                'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
                'form_rendered_at' => $this->safeFormRenderedAt(),
            ]);
        }

        $response = $this->post('/register', [
            'name' => 'Blocked User',
            'salon_name' => 'Salão Bloqueado',
            'email' => 'blocked@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $response->assertStatus(429);
        $this->assertDatabaseMissing('users', ['email' => 'blocked@example.com']);
    }

    public function test_registration_fails_when_recaptcha_score_is_too_low(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        config(['services.recaptcha.secret_key' => 'fake-secret']);
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response([
                'success' => true,
                'action' => 'register',
                'score' => 0.1,
            ]),
        ]);

        $response = $this->post('/register', [
            'name' => 'Low Score Bot',
            'salon_name' => 'Salão Low Score',
            'email' => 'lowscore@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
            'recaptcha_token' => 'some-token',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'lowscore@example.com']);
    }

    public function test_registration_fails_when_recaptcha_action_mismatches(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        config(['services.recaptcha.secret_key' => 'fake-secret']);
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response([
                'success' => true,
                'action' => 'login',
                'score' => 0.9,
            ]),
        ]);

        $response = $this->post('/register', [
            'name' => 'Wrong Action',
            'salon_name' => 'Salão Wrong Action',
            'email' => 'wrongaction@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
            'recaptcha_token' => 'some-token',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'wrongaction@example.com']);
    }

    public function test_registration_fails_when_recaptcha_token_is_missing(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        config(['services.recaptcha.secret_key' => 'fake-secret']);
        Http::fake();

        $response = $this->post('/register', [
            'name' => 'No Token',
            'salon_name' => 'Salão No Token',
            'email' => 'notoken@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'notoken@example.com']);
        Http::assertNothingSent();
    }

    public function test_registration_succeeds_when_recaptcha_passes(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        config(['services.recaptcha.secret_key' => 'fake-secret']);
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response([
                'success' => true,
                'action' => 'register',
                'score' => 0.9,
            ]),
        ]);

        $response = $this->post('/register', [
            'name' => 'Good Human',
            'salon_name' => 'Salão Bom Humano',
            'email' => 'goodhuman@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
            'recaptcha_token' => 'some-token',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseHas('users', ['email' => 'goodhuman@example.com']);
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
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'test@example.com')->first();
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
            'form_rendered_at' => $this->safeFormRenderedAt(),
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
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $user = User::where('email', 'dono@example.com')->first();
        $this->assertNotNull($user);

        $this->assertNotNull($user->current_organization_id, 'User must have a current_organization_id after registration');

        $org = Organization::find($user->current_organization_id);
        $this->assertNotNull($org, 'Organization must exist');
        $this->assertEquals('Salão da Esquina', $org->name);
        $this->assertEquals('salao-da-esquina', $org->slug);
        $this->assertEquals('trial', $org->status);
        $this->assertEquals('basic', $org->plan);

        $this->assertTrue($user->organizations()->where('organizations.id', $org->id)->exists());
        $this->assertEquals('admin', $user->organizations()->where('organizations.id', $org->id)->first()->pivot->role);
    }

    public function test_registration_generates_unique_slug_when_name_collides(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        Organization::create([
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
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $user = User::where('email', 'outro@example.com')->first();
        $this->assertNotNull($user);

        $org = Organization::find($user->current_organization_id);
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
            'form_rendered_at' => $this->safeFormRenderedAt(),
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
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $user = User::where('email', 'com-categorias@example.com')->first();
        $this->assertNotNull($user);

        $org = Organization::find($user->current_organization_id);
        $this->assertNotNull($org);

        foreach (ExpenseCategory::DEFAULTS as $name) {
            $this->assertDatabaseHas('expense_categories', [
                'organization_id' => $org->id,
                'name' => $name,
            ]);
        }

        $this->assertEquals(count(ExpenseCategory::DEFAULTS), ExpenseCategory::where('organization_id', $org->id)->count());
    }

    public function test_registration_creates_subscription_with_trialing_status(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $this->post('/register', [
            'name' => 'Assinante Teste',
            'salon_name' => 'Salão Assinante',
            'email' => 'assinante@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $user = User::where('email', 'assinante@example.com')->first();
        $this->assertNotNull($user);

        $org = Organization::find($user->current_organization_id);
        $this->assertNotNull($org);

        $plan = Plan::where('slug', 'basic')->first();
        $this->assertNotNull($plan);

        $this->assertDatabaseHas('subscriptions', [
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'trialing',
            'provider' => 'manual',
        ]);

        $subscription = Subscription::where('organization_id', $org->id)->first();
        $this->assertNotNull($subscription);
        $this->assertNotNull($subscription->trial_ends_at);
        $this->assertEqualsWithDelta(
            now()->addDays(14)->timestamp,
            $subscription->trial_ends_at->timestamp,
            2,
        );
    }

    public function test_registration_user_attached_as_admin_to_org(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $this->post('/register', [
            'name' => 'Admin Teste',
            'salon_name' => 'Salão Admin',
            'email' => 'admin-teste@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $user = User::where('email', 'admin-teste@example.com')->first();
        $this->assertNotNull($user);

        $org = Organization::find($user->current_organization_id);
        $this->assertNotNull($org);

        $this->assertTrue($user->organizations()->where('organizations.id', $org->id)->exists());
        $this->assertEquals('admin', $user->organizations()->where('organizations.id', $org->id)->first()->pivot->role);
    }

    public function test_registration_fails_when_basic_plan_is_missing(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        Plan::where('slug', 'basic')->delete();

        $this->withoutExceptionHandling();

        $this->expectException(ModelNotFoundException::class);

        $this->post('/register', [
            'name' => 'Sem Plano',
            'salon_name' => 'Salão Sem Plano',
            'email' => 'sem-plano@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);
    }

    public function test_registration_trial_ends_at_uses_plan_trial_days_of_7(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        Plan::where('slug', 'basic')->update(['trial_days' => 7]);

        $this->post('/register', [
            'name' => 'Trial 7',
            'salon_name' => 'Salão Trial 7',
            'email' => 'trial-7@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $user = User::where('email', 'trial-7@example.com')->first();
        $this->assertNotNull($user);

        $org = Organization::find($user->current_organization_id);
        $this->assertNotNull($org);

        $subscription = Subscription::where('organization_id', $org->id)->first();
        $this->assertNotNull($subscription);
        $this->assertNotNull($subscription->trial_ends_at);
        $this->assertEqualsWithDelta(
            now()->addDays(7)->timestamp,
            $subscription->trial_ends_at->timestamp,
            5,
        );
    }

    public function test_registration_trial_ends_at_uses_plan_trial_days_of_30(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        Plan::where('slug', 'basic')->update(['trial_days' => 30]);

        $this->post('/register', [
            'name' => 'Trial 30',
            'salon_name' => 'Salão Trial 30',
            'email' => 'trial-30@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $user = User::where('email', 'trial-30@example.com')->first();
        $this->assertNotNull($user);

        $org = Organization::find($user->current_organization_id);
        $this->assertNotNull($org);

        $subscription = Subscription::where('organization_id', $org->id)->first();
        $this->assertNotNull($subscription);
        $this->assertNotNull($subscription->trial_ends_at);
        $this->assertEqualsWithDelta(
            now()->addDays(30)->timestamp,
            $subscription->trial_ends_at->timestamp,
            5,
        );
    }

    public function test_registration_trial_ends_at_defaults_to_14_from_seeder(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $basic = Plan::where('slug', 'basic')->first();
        $this->assertNotNull($basic);
        $this->assertSame(14, $basic->trial_days, 'Seeder must keep the launch trial_days at 14.');

        $this->post('/register', [
            'name' => 'Trial Default',
            'salon_name' => 'Salão Trial Default',
            'email' => 'trial-default@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $user = User::where('email', 'trial-default@example.com')->first();
        $this->assertNotNull($user);

        $org = Organization::find($user->current_organization_id);
        $this->assertNotNull($org);

        $subscription = Subscription::where('organization_id', $org->id)->first();
        $this->assertNotNull($subscription);
        $this->assertNotNull($subscription->trial_ends_at);
        $this->assertEqualsWithDelta(
            now()->addDays(14)->timestamp,
            $subscription->trial_ends_at->timestamp,
            5,
        );
    }

    public function test_registration_writes_subscription_started_audit_log_row(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $this->post('/register', [
            'name' => 'Audit Test',
            'salon_name' => 'Salão Audit',
            'email' => 'audit@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => $this->safeFormRenderedAt(),
        ]);

        $user = User::where('email', 'audit@example.com')->first();
        $this->assertNotNull($user);

        $org = Organization::find($user->current_organization_id);
        $this->assertNotNull($org);

        $plan = Plan::where('slug', 'basic')->first();
        $this->assertNotNull($plan);

        $log = AuditLog::where('action', 'subscription.started')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log, 'subscription.started audit log row must be written by startTrial during signup');
        $this->assertSame($user->id, $log->actor_id, 'actor must be the user who registered');
        $this->assertSame('signup', $log->metadata['source']);
        $this->assertSame($plan->slug, $log->metadata['plan']);
        $this->assertSame($plan->trial_days, $log->metadata['trial_days']);
        $this->assertArrayHasKey('trial_ends_at', $log->metadata);
    }
}
