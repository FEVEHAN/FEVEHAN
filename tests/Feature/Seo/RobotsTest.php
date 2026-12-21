<?php

namespace Tests\Feature\Seo;

use App\Support\RoutePlan;
use Tests\TestCase;

/**
 * robots.txt: the design system's text (design-system/robots.txt), read
 * from the registered routes.
 */
class RobotsTest extends TestCase
{
    public function test_robots_txt_welcomes_crawlers_and_names_the_sitemap(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $text = $response->getContent();

        $this->assertStringStartsWith("User-agent: *\nAllow: /\nDisallow: /", $text);
        $this->assertStringEndsWith("\n\nSitemap: ".shop_url('sitemap.xml')."\nSitemap: ".shop_url('sitemap-tr.xml')."\nSitemap: ".shop_url('sitemap-en.xml')."\n", $text);
        $this->assertMatchesRegularExpression('/\A(User-agent: \*\nAllow: \/\n)(Disallow: \/[a-z0-9\/-]+\/\n)+\n(Sitemap: \S+\n)+\z/', $text);
    }

    public function test_every_personal_path_of_the_design_system_is_disallowed_in_both_languages(): void
    {
        $lines = explode("\n", $this->get('/robots.txt')->getContent());
        $design = array_filter(
            file(dirname(__DIR__, 4).'/design-system/robots.txt', FILE_IGNORE_NEW_LINES) ?: [],
            fn (string $line): bool => str_starts_with($line, 'Disallow: '),
        );

        $this->assertNotEmpty($design);

        foreach ($design as $line) {
            $this->assertContains($line, $lines);
        }

        $this->assertContains('Disallow: /hesabim/', $lines);
        $this->assertContains('Disallow: /en/account/', $lines);
        $this->assertContains('Disallow: /bulten/onay/', $lines);
        $this->assertContains('Disallow: /koku-bulucu/sonuc/', $lines);
        $this->assertContains('Disallow: /cevrimdisi/', $lines);
    }

    public function test_no_public_page_is_disallowed(): void
    {
        $lines = explode("\n", $this->get('/robots.txt')->getContent());

        foreach (RoutePlan::publicPaths() as $path) {
            $this->assertNotContains('Disallow: '.$path, $lines, "{$path} is a public page");
        }

        $this->assertNotContains('Disallow: /', $lines);
        $this->assertNotContains('Disallow: /en/', $lines);
    }
}
