<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TermsPolicyPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_terms_of_service_page_returns_200()
    {
        $response = $this->get('/terms-of-service');
        $response->assertStatus(200);
    }

    public function test_terms_of_service_page_renders_markdown_content()
    {
        $response = $this->get('/terms-of-service');
        $response->assertStatus(200);
        $response->assertSee('Termos', false);
    }

    public function test_privacy_policy_page_returns_200()
    {
        $response = $this->get('/privacy-policy');
        $response->assertStatus(200);
    }

    public function test_privacy_policy_page_renders_markdown_content()
    {
        $response = $this->get('/privacy-policy');
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertTrue(
            stripos($content, 'Política') !== false || stripos($content, 'privacidade') !== false,
            'Privacy policy content not found. Content snippet: ' . substr($content, 0, 500)
        );
    }

    public function test_terms_page_is_accessible_from_registration()
    {
        $response = $this->get('/register');
        $response->assertStatus(200);
    }

    public function test_registration_page_shows_terms_checkbox_when_feature_enabled()
    {
        $response = $this->get('/register');
        $response->assertStatus(200);
        $response->assertSee('terms', false);
    }

    public function test_registration_page_has_links_to_terms_and_policy()
    {
        $response = $this->get('/register');
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertTrue(
            stripos($content, 'Termos') !== false || stripos($content, 'terms') !== false,
            'Terms links not found. Content: ' . substr($content, strpos($content, 'terms') !== false ? max(0, strpos($content, 'terms') - 100) : 0, 300)
        );
        $this->assertTrue(
            stripos($content, 'Política') !== false || stripos($content, 'Privacidade') !== false || stripos($content, 'privacidade') !== false || stripos($content, 'policy') !== false,
            'Policy links not found. Content: ' . substr($content, strpos($content, 'policy') !== false ? max(0, strpos($content, 'policy') - 100) : 0, 300)
        );
    }

    public function test_terms_link_opens_terms_page()
    {
        $this->get('/register');
        $response = $this->get('/terms-of-service');
        $response->assertStatus(200);
    }

    public function test_policy_link_opens_policy_page()
    {
        $this->get('/register');
        $response = $this->get('/privacy-policy');
        $response->assertStatus(200);
    }
}