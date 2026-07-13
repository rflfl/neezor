<?php

namespace Tests\Feature;

use App\Http\Responses\LoginResponse;
use App\Http\Responses\RegisterResponse;
use App\Models\Config;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Fortify\Features;
use Laravel\Jetstream\Jetstream;
use Tests\TestCase;

class SubdomainRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Plan::factory()->create(['slug' => 'basic']);
        Config::create(['key' => 'terms_version', 'value' => '1.0.0']);
        Config::create(['key' => 'policy_version', 'value' => '1.0.0']);
    }

    public function test_registration_redirects_to_subdomain_when_parent_domain_set(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        config(['app.parent_domain' => 'neezor.app.br']);

        $response = $this->post('/register', [
            'name' => 'Test User',
            'salon_name' => 'Salão da Esquina',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        // The scheme follows the request scheme (http in the test env,
        // https in production), so we assert on the path + host.
        $target = $response->headers->get('Location');
        $this->assertStringContainsString('salao-da-esquina.neezor.app.br', $target);
        $this->assertStringEndsWith('/dashboard', $target);
    }

    public function test_registration_stays_on_apex_when_parent_domain_unset(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        config(['app.parent_domain' => null]);

        $response = $this->post('/register', [
            'name' => 'Test User',
            'salon_name' => 'Salão da Esquina',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_login_redirects_to_subdomain_when_parent_domain_set(): void
    {
        config(['app.parent_domain' => 'neezor.app.br']);

        $org = Organization::factory()->create(['slug' => 'meu-salao']);
        $user = User::factory()->create([
            'email' => 'admin@meusalao.com',
            'current_organization_id' => $org->id,
        ]);
        // The User model casts password as 'hashed', so plain text is
        // auto-hashed on save — no need to call bcrypt() manually.
        $user->update(['password' => 'password']);
        $user->organizations()->attach($org, ['role' => 'admin']);

        TenantManager::setCurrentTenant($org);

        $response = $this->post('/login', [
            'email' => 'admin@meusalao.com',
            'password' => 'password',
        ]);

        $target = $response->headers->get('Location');
        $this->assertStringContainsString('meu-salao.neezor.app.br', $target);
        $this->assertStringEndsWith('/dashboard', $target);
    }

    public function test_login_falls_back_to_intended_path_on_subdomain(): void
    {
        config(['app.parent_domain' => 'neezor.app.br']);

        $org = Organization::factory()->create(['slug' => 'meu-salao']);
        $user = User::factory()->create([
            'email' => 'admin@meusalao.com',
            'current_organization_id' => $org->id,
        ]);
        $user->update(['password' => 'password']);
        $user->organizations()->attach($org, ['role' => 'admin']);

        TenantManager::setCurrentTenant($org);

        $this->session(['url.intended' => 'http://neezor.app.br/relatorios']);

        $response = $this->post('/login', [
            'email' => 'admin@meusalao.com',
            'password' => 'password',
        ]);

        $target = $response->headers->get('Location');
        $this->assertStringContainsString('meu-salao.neezor.app.br', $target);
        $this->assertStringEndsWith('/relatorios', $target);
    }

    public function test_login_stays_on_apex_when_parent_domain_unset(): void
    {
        config(['app.parent_domain' => null]);

        $org = Organization::factory()->create(['slug' => 'meu-salao']);
        $user = User::factory()->create([
            'email' => 'admin@meusalao.com',
            'current_organization_id' => $org->id,
        ]);
        $user->update(['password' => 'password']);
        $user->organizations()->attach($org, ['role' => 'admin']);

        TenantManager::setCurrentTenant($org);

        $response = $this->post('/login', [
            'email' => 'admin@meusalao.com',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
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

    public function test_login_returns_409_with_inertia_location_when_x_inertia_header_present(): void
    {
        config(['app.parent_domain' => 'neezor.app.br']);

        $org = Organization::factory()->create(['slug' => 'meu-salao']);
        $user = User::factory()->create([
            'email' => 'admin@meusalao.com',
            'current_organization_id' => $org->id,
        ]);
        $user->update(['password' => 'password']);
        $user->organizations()->attach($org, ['role' => 'admin']);

        TenantManager::setCurrentTenant($org);

        $response = $this->withHeader('X-Inertia', 'true')->post('/login', [
            'email' => 'admin@meusalao.com',
            'password' => 'password',
        ]);

        $response->assertStatus(409);
        $response->assertHeader('X-Inertia-Location', 'http://meu-salao.neezor.app.br/dashboard');
    }

    public function test_login_returns_302_when_x_inertia_header_absent(): void
    {
        config(['app.parent_domain' => 'neezor.app.br']);

        $org = Organization::factory()->create(['slug' => 'meu-salao']);
        $user = User::factory()->create([
            'email' => 'admin@meusalao.com',
            'current_organization_id' => $org->id,
        ]);
        $user->update(['password' => 'password']);
        $user->organizations()->attach($org, ['role' => 'admin']);

        TenantManager::setCurrentTenant($org);

        $response = $this->post('/login', [
            'email' => 'admin@meusalao.com',
            'password' => 'password',
        ]);

        $response->assertStatus(302);
        $this->assertStringContainsString('meu-salao.neezor.app.br', $response->headers->get('Location'));
    }

    public function test_login_resolves_tenant_from_user_when_tenant_manager_is_empty(): void
    {
        config(['app.parent_domain' => 'neezor.app.br']);
        TenantManager::clearCurrentTenant();

        $org = Organization::factory()->create(['slug' => 'meu-salao']);
        $user = User::factory()->create([
            'email' => 'admin@meusalao.com',
            'current_organization_id' => $org->id,
        ]);
        $user->update(['password' => 'password']);
        $user->organizations()->attach($org, ['role' => 'admin']);

        $response = $this->post('/login', [
            'email' => 'admin@meusalao.com',
            'password' => 'password',
        ]);

        $target = $response->headers->get('Location');
        $this->assertNotNull($target);
        $this->assertStringContainsString('meu-salao.neezor.app.br', $target);
        $this->assertStringEndsWith('/dashboard', $target);
    }

    public function test_login_falls_back_to_users_first_organization_when_current_organization_unset(): void
    {
        config(['app.parent_domain' => 'neezor.app.br']);
        TenantManager::clearCurrentTenant();

        $org = Organization::factory()->create(['slug' => 'salao-vellas']);
        $user = User::factory()->create([
            'email' => 'admin@salao.com',
            'current_organization_id' => null,
        ]);
        $user->update(['password' => 'password']);
        $user->organizations()->attach($org, ['role' => 'admin']);

        $response = $this->post('/login', [
            'email' => 'admin@salao.com',
            'password' => 'password',
        ]);

        $target = $response->headers->get('Location');
        $this->assertStringContainsString('salao-vellas.neezor.app.br', $target);
    }

    public function test_registration_returns_409_with_inertia_location_when_x_inertia_header_present(): void
    {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }

        config(['app.parent_domain' => 'neezor.app.br']);

        $response = $this->withHeader('X-Inertia', 'true')->post('/register', [
            'name' => 'Test User',
            'salon_name' => 'Salão da Esquina',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        ]);

        $response->assertStatus(409);
        $response->assertHeader('X-Inertia-Location', 'http://salao-da-esquina.neezor.app.br/dashboard');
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

    public function test_super_admin_login_returns_409_with_inertia_header(): void
    {
        $user = User::factory()->create(['is_super_admin' => true]);
        $user->update(['password' => 'password']);

        $response = $this->withHeader('X-Inertia', 'true')->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertStatus(409);
        $response->assertHeader('X-Inertia-Location', '/admin');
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

    public function test_super_admin_login_skips_tenant_resolution(): void
    {
        config(['app.parent_domain' => 'neezor.app.br']);
        TenantManager::clearCurrentTenant();

        $org = Organization::factory()->create(['slug' => 'meu-salao']);
        $user = User::factory()->create([
            'is_super_admin' => true,
            'current_organization_id' => $org->id,
        ]);
        $user->update(['password' => 'password']);
        $user->organizations()->attach($org, ['role' => 'admin']);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/admin');
    }
}
