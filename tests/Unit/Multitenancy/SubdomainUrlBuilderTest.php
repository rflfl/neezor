<?php

namespace Tests\Unit\Multitenancy;

use App\Models\Organization;
use App\Multitenancy\SubdomainUrlBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class SubdomainUrlBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.parent_domain' => 'neezor.app.br']);
    }

    public function test_builds_url_for_tenant_with_slug(): void
    {
        $org = Organization::factory()->create(['slug' => 'salao-da-esquina']);

        $request = Request::create('https://neezor.app.br/register', 'POST');
        $builder = new SubdomainUrlBuilder();

        $url = $builder->buildFor($org, $request, '/dashboard');

        $this->assertSame('https://salao-da-esquina.neezor.app.br/dashboard', $url);
    }

    public function test_uses_http_when_request_is_not_secure(): void
    {
        $org = Organization::factory()->create(['slug' => 'salao']);

        $request = Request::create('http://neezor.app.br/login', 'POST');
        $builder = new SubdomainUrlBuilder();

        $url = $builder->buildFor($org, $request, '/dashboard');

        $this->assertSame('http://salao.neezor.app.br/dashboard', $url);
    }

    public function test_returns_null_when_no_tenant(): void
    {
        $request = Request::create('https://neezor.app.br/login', 'POST');
        $builder = new SubdomainUrlBuilder();

        $this->assertNull($builder->buildFor(null, $request, '/dashboard'));
    }

    public function test_returns_null_when_tenant_has_no_slug(): void
    {
        // Bypass the mutator by writing the raw attribute, simulating a
        // tenant record whose slug is null in the database (e.g. legacy
        // row that pre-dates the slug generator).
        $org = new Organization(['name' => 'Test']);
        $org->setRawAttributes(['name' => 'Test', 'slug' => null], sync: true);

        $request = Request::create('https://neezor.app.br/login', 'POST');
        $builder = new SubdomainUrlBuilder();

        $this->assertNull($builder->buildFor($org, $request, '/dashboard'));
    }

    public function test_returns_null_when_parent_domain_unset(): void
    {
        config(['app.parent_domain' => null]);

        $org = Organization::factory()->create(['slug' => 'salao']);

        $request = Request::create('https://neezor.app.br/login', 'POST');
        $builder = new SubdomainUrlBuilder();

        $this->assertNull($builder->buildFor($org, $request, '/dashboard'));
    }

    public function test_normalizes_leading_slash_in_path(): void
    {
        $org = Organization::factory()->create(['slug' => 'salao']);

        $request = Request::create('https://neezor.app.br/login', 'POST');
        $builder = new SubdomainUrlBuilder();

        $url = $builder->buildFor($org, $request, 'dashboard');

        $this->assertSame('https://salao.neezor.app.br/dashboard', $url);
    }
}
