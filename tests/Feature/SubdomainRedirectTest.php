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
}
