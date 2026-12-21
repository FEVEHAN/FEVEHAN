<?php

namespace Tests\Feature\Seo;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StyleguideTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_styleguide_opens_noindex_with_its_addresses_under_design(): void
    {
        $html = $this->get('/design')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->getContent();

        $this->assertStringContainsString('href="/design/css/design-system.css"', $html);
        $this->assertStringContainsString('href="/design/color.html"', $html);
        $this->assertDoesNotMatchRegularExpression('#(?:href|src)="/(?:_styleguide|css|js|assets|templates)/#', $html);

        $this->get('/design/color.html')->assertOk();
        $this->get('/design/templates/home.html')->assertOk();
        $this->get('/design/css/design-system.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
    }

    public function test_only_the_published_folders_are_served(): void
    {
        $this->get('/design/src/data.py')->assertNotFound();
        $this->get('/design/package.json')->assertNotFound();
        $this->get('/design/templates/../package.json')->assertNotFound();
        $this->get('/design/assets/../src/data.py')->assertNotFound();
        $this->get('/design/no-such-page.html')->assertNotFound();
    }

    public function test_it_is_closed_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/design')->assertNotFound();
        $this->get('/design/color.html')->assertNotFound();
    }
}
