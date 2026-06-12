<?php

namespace Tests\Unit\Multitenancy;

use App\Models\Organization;
use App\Multitenancy\SubdomainTenantFinder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class SubdomainTenantFinderTest extends TestCase
{
    use RefreshDatabase;

    public function test_extracts_subdomain_and_finds_active_org(): void
    {
        $org = Organization::factory()->create([
            'slug' => 'cliente',
            'status' => 'active',
        ]);

        $request = Request::create('https://cliente.neezor.app.br/api/test');
        $finder = new SubdomainTenantFinder();

        $result = $finder->find($request);

        $this->assertNotNull($result);
        $this->assertEquals($org->id, $result->id);
        $this->assertEquals('cliente', $result->slug);
    }

    public function test_returns_null_when_no_subdomain_present(): void
    {
        $request = Request::create('https://neezor.app.br/api/test');
        $finder = new SubdomainTenantFinder();

        $result = $finder->find($request);

        $this->assertNull($result);
    }

    public function test_ignores_reserved_subdomains(): void
    {
        Organization::factory()->create(['slug' => 'www']);
        Organization::factory()->create(['slug' => 'app']);
        Organization::factory()->create(['slug' => 'api']);
        Organization::factory()->create(['slug' => 'admin']);

        $finder = new SubdomainTenantFinder();

        foreach (['www', 'app', 'api', 'admin'] as $reserved) {
            $request = Request::create("https://{$reserved}.neezor.app.br/api/test");
            $result = $finder->find($request);

            $this->assertNull($result, "Subdomain '{$reserved}' should be ignored");
        }
    }

    public function test_ignores_all_reserved_subdomains_in_service_list(): void
    {
        // Reserved subdomains must NOT resolve to an organization even
        // if one happens to exist with that slug. The reserved list
        // is owned by OrganizationSlugService::RESERVED_SLUGS.
        foreach (\App\Multitenancy\OrganizationSlugService::RESERVED_SLUGS as $reserved) {
            Organization::factory()->create([
                'slug' => $reserved,
                'status' => 'active',
            ]);
        }

        $finder = new SubdomainTenantFinder();

        foreach (\App\Multitenancy\OrganizationSlugService::RESERVED_SLUGS as $reserved) {
            $request = Request::create("https://{$reserved}.neezor.app.br/api/test");
            $result = $finder->find($request);

            $this->assertNull($result, "Subdomain '{$reserved}' should be ignored");
        }
    }

    public function test_returns_null_when_subdomain_does_not_match_any_org(): void
    {
        Organization::factory()->create(['slug' => 'cliente']);

        $request = Request::create('https://inexistente.neezor.app.br/api/test');
        $finder = new SubdomainTenantFinder();

        $result = $finder->find($request);

        $this->assertNull($result);
    }

    public function test_returns_null_when_org_exists_but_is_inactive(): void
    {
        Organization::factory()->create([
            'slug' => 'cliente',
            'status' => 'inactive',
        ]);

        $request = Request::create('https://cliente.neezor.app.br/api/test');
        $finder = new SubdomainTenantFinder();

        $result = $finder->find($request);

        $this->assertNull($result);
    }
}
