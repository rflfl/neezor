<?php

namespace Tests\Feature;

use App\Http\Responses\LoginResponse;
use App\Http\Responses\RegisterResponse;
use App\Models\Config;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Laravel\Jetstream\Jetstream;
use Tests\TestCase;

class AuthRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Plan::factory()->create(['slug' => 'basic']);
        Config::create(['key' => 'terms_version', 'value' => '1.0.0']);
        Config::create(['key' => 'policy_version', 'value' => '1.0.0']);
    }

    public function test_login_redirects_to_dashboard_on_same_host(): void
    {
        $org = Organization::factory()->create(['slug' => 'meu-salao']);
        $user = User::factory()->create([
            'email' => 'admin@meusalao.com',
            'current_organization_id' => $org->id,
        ]);
        // The User model casts password as 'hashed', so plain text is
        // auto-hashed on save — no need to call bcrypt() manually.
        $user->update(['password' => 'password']);
        $user->organizations()->attach($org, ['role' => 'admin']);

        $response = $this->post('/login', [
            'email' => 'admin@meusalao.com',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_login_redirects_to_intended_path(): void
    {
        $org = Organization::factory()->create(['slug' => 'meu-salao']);
        $user = User::factory()->create([
            'email' => 'admin@meusalao.com',
            'current_organization_id' => $org->id,
        ]);
        $user->update(['password' => 'password']);
        $user->organizations()->attach($org, ['role' => 'admin']);

        $this->session(['url.intended' => 'http://localhost/relatorios']);

        $response = $this->post('/login', [
            'email' => 'admin@meusalao.com',
            'password' => 'password',
        ]);

        $response->assertRedirect('/relatorios');
    }

    public function test_new_registrant_redirects_to_dashboard_on_same_host(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        $response = $this->post('/register', [
            'name' => 'Test User',
            'salon_name' => 'Salão da Esquina',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
            'form_rendered_at' => (int) round(microtime(true) * 1000) - 3000,
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_super_admin_login_redirects_to_admin(): void
    {
        $user = User::factory()->create(['is_super_admin' => true]);
        $user->update(['password' => 'password']);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/admin');
    }

    public function test_super_admin_login_ignores_intended_url(): void
    {
        $user = User::factory()->create(['is_super_admin' => true]);
        $user->update(['password' => 'password']);

        $this->session(['url.intended' => '/admin/tenants/123']);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/admin');
    }

    public function test_register_response_contract_is_bound(): void
    {
        $this->assertInstanceOf(
            RegisterResponse::class,
            $this->app->make(\Laravel\Fortify\Contracts\RegisterResponse::class)
        );
    }

    public function test_login_response_contract_is_bound(): void
    {
        $this->assertInstanceOf(
            LoginResponse::class,
            $this->app->make(\Laravel\Fortify\Contracts\LoginResponse::class)
        );
    }
}
