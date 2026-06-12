<?php

namespace Tests\Unit\Multitenancy;

use App\Models\Organization;
use App\Multitenancy\OrganizationSlugService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationSlugServiceTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationSlugService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new OrganizationSlugService();
    }

    public function test_normalize_strips_accents_and_lowercases(): void
    {
        $this->assertSame('salao-do-joao', $this->service->normalize('Salão do João'));
        $this->assertSame('cafe-com-leite', $this->service->normalize('Café com Leite'));
        $this->assertSame('estetica-bella-vitta', $this->service->normalize('Estética Bella Vittà'));
    }

    public function test_normalize_replaces_spaces_and_punctuation_with_hyphens(): void
    {
        $this->assertSame('hello-world', $this->service->normalize('Hello World!'));
        $this->assertSame('a-b-c', $this->service->normalize('A & B & C'));
        // Str::slug strips "ç" → "c" and "&" → "", so we get
        // "corte-coloracao" (no double-hyphen, no ampersand in output).
        $this->assertSame('corte-coloracao', $this->service->normalize('Corte & Coloração'));
    }

    public function test_normalize_collapses_hyphens(): void
    {
        $this->assertSame('foo-bar', $this->service->normalize('Foo   ---   Bar'));
        $this->assertSame('foo-bar', $this->service->normalize('Foo---Bar'));
    }

    public function test_normalize_trims_leading_and_trailing_hyphens(): void
    {
        $this->assertSame('foo-bar', $this->service->normalize('---foo-bar---'));
        $this->assertSame('foo-bar', $this->service->normalize('--foo--bar--'));
    }

    public function test_normalize_falls_back_to_default_for_empty_input(): void
    {
        $this->assertSame('salao', $this->service->normalize(null));
        $this->assertSame('salao', $this->service->normalize(''));
        $this->assertSame('salao', $this->service->normalize('---'));
        $this->assertSame('salao', $this->service->normalize('   '));
    }

    public function test_normalize_truncates_to_max_length(): void
    {
        $long = str_repeat('a', 100);
        $normalized = $this->service->normalize($long);

        $this->assertLessThanOrEqual(OrganizationSlugService::MAX_LENGTH, strlen($normalized));
    }

    public function test_is_valid_accepts_well_formed_slugs(): void
    {
        $this->assertTrue($this->service->isValid('cliente'));
        $this->assertTrue($this->service->isValid('meu-salao'));
        $this->assertTrue($this->service->isValid('abc-123'));
        $this->assertTrue($this->service->isValid('a1b2c3'));
    }

    public function test_is_valid_rejects_invalid_slugs(): void
    {
        $this->assertFalse($this->service->isValid(''));
        $this->assertFalse($this->service->isValid('a'));
        $this->assertFalse($this->service->isValid('-foo'));
        $this->assertFalse($this->service->isValid('foo-'));
        $this->assertFalse($this->service->isValid('Foo'));
        $this->assertFalse($this->service->isValid('foo bar'));
        $this->assertFalse($this->service->isValid('foo_bar'));
    }

    public function test_is_valid_rejects_oversized_slugs(): void
    {
        $oversized = str_repeat('a', OrganizationSlugService::MAX_LENGTH + 1);
        $this->assertFalse($this->service->isValid($oversized));
    }

    public function test_is_reserved_detects_reserved_subdomains(): void
    {
        $this->assertTrue($this->service->isReserved('www'));
        $this->assertTrue($this->service->isReserved('app'));
        $this->assertTrue($this->service->isReserved('api'));
        $this->assertTrue($this->service->isReserved('admin'));
        $this->assertTrue($this->service->isReserved('mail'));
    }

    public function test_is_reserved_allows_normal_slugs(): void
    {
        $this->assertFalse($this->service->isReserved('cliente'));
        $this->assertFalse($this->service->isReserved('meu-salao'));
    }

    public function test_ensure_valid_throws_for_invalid_slugs(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->ensureValid('Foo Bar');
    }

    public function test_ensure_valid_throws_for_reserved_slugs(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->ensureValid('www');
    }

    public function test_generate_unique_appends_counter_on_collision(): void
    {
        Organization::factory()->create(['slug' => 'salao-da-esquina']);

        $generated = $this->service->generateUnique('Salão da Esquina');

        $this->assertSame('salao-da-esquina-1', $generated);
    }

    public function test_generate_unique_keeps_normalizing_after_collision(): void
    {
        // Pre-existing slug uses a different normalization (with the
        // middle hyphen). The fresh normalization of "Corte & Coloração"
        // produces "corte-coloracao" (no & → no double-hyphen), so
        // there is no collision and the generator returns the base.
        Organization::factory()->create(['slug' => 'corte-e-coloracao']);

        $generated = $this->service->generateUnique('Corte & Coloração');

        $this->assertSame('corte-coloracao', $generated);
    }

    public function test_generate_unique_appends_counter_when_normalized_slug_already_exists(): void
    {
        Organization::factory()->create(['slug' => 'corte-coloracao']);

        $generated = $this->service->generateUnique('Corte & Coloração');

        $this->assertSame('corte-coloracao-1', $generated);
    }

    public function test_generate_unique_uses_default_when_name_is_empty(): void
    {
        Organization::factory()->create(['slug' => 'salao']);

        $generated = $this->service->generateUnique('');

        $this->assertSame('salao-1', $generated);
    }

    public function test_generate_unique_with_override_uses_provided_slug(): void
    {
        Organization::factory()->create(['slug' => 'meu-salao']);

        $generated = $this->service->generateUniqueWithOverride('meu-salao-novo', 'Whatever');

        $this->assertSame('meu-salao-novo', $generated);
    }

    public function test_generate_unique_with_override_appends_counter_on_collision(): void
    {
        Organization::factory()->create(['slug' => 'meu-salao']);

        $generated = $this->service->generateUniqueWithOverride('meu-salao', 'Whatever');

        $this->assertSame('meu-salao-1', $generated);
    }

    public function test_generate_unique_with_override_falls_back_to_name_when_override_invalid(): void
    {
        $generated = $this->service->generateUniqueWithOverride('Foo Bar', 'Salão Top');

        $this->assertSame('salao-top', $generated);
    }

    public function test_generate_unique_with_override_falls_back_to_name_when_override_empty(): void
    {
        $generated = $this->service->generateUniqueWithOverride(null, 'Salão Top');

        $this->assertSame('salao-top', $generated);
    }

    public function test_organization_model_normalizes_slug_via_mutator(): void
    {
        $org = Organization::create([
            'name' => 'Salão do João',
            'slug' => '  Salão  do  João!!  ',
            'status' => 'active',
            'plan' => 'trial',
        ]);

        $this->assertSame('salao-do-joao', $org->slug);
    }

    public function test_organization_model_normalizes_slug_in_seeders_path(): void
    {
        $org = Organization::firstOrCreate(
            ['slug' => '---Foo---Bar---'],
            ['name' => 'Foo Bar', 'status' => 'active', 'plan' => 'basic']
        );

        $this->assertSame('foo-bar', $org->slug);
    }
}
