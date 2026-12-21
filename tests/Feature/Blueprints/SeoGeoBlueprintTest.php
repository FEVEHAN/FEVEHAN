<?php

namespace Tests\Feature\Blueprints;

use App\Support\Format;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

/**
 * docs/20-architecture/20-seo-geo.md: what the HTML says without a script,
 * the head, the sitemaps, the structured data, the robots rules, the mirrors
 * and the small well-known files.
 */
class SeoGeoBlueprintTest extends TestCase
{
    use RefreshDatabase;
    use RequestsSlashAddresses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
    }

    private function blocks(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $matches);

        return array_map(fn (string $json): array => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $matches[1]);
    }

    public function test_the_content_is_in_the_html_without_any_script(): void
    {
        $html = (string) $this->get('/oda-kokusu/')->assertOk()->getContent();
        $text = preg_replace('#<script\b.*?</script>#s', '', $html);

        $this->assertStringContainsString('<h1 class="title-lg">Oda Kokusu</h1>', $text);
        $this->assertStringContainsString('class="product-grid', $text);
        $this->assertStringContainsString('Hangi Koku Size Göre?', $text);
        $this->assertStringNotContainsString('<noscript><meta http-equiv="refresh"', $html);
    }

    public function test_a_public_page_has_title_description_canonical_hreflang_and_social_cards(): void
    {
        $html = (string) $this->get('/oda-kokusu/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<title>[^<]+</title>#', $html);
        $this->assertStringContainsString('<meta name="description" content="', $html);
        $this->assertStringContainsString('<link rel="canonical" href="', $html);
        foreach (['hreflang="tr"', 'hreflang="en"', 'hreflang="x-default"', 'property="og:title"', 'name="twitter:card"'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
    }

    public function test_the_home_page_has_organization_and_website_in_one_graph_linked_by_id(): void
    {
        $blocks = $this->blocks((string) $this->get('/')->assertOk()->getContent());
        $graph = collect($blocks)->first(fn (array $block): bool => isset($block['@graph']))['@graph'] ?? [];
        $ids = collect($graph)->pluck('@id')->all();

        $this->assertEqualsCanonicalizing(['Organization', 'WebSite'], collect($graph)->pluck('@type')->all());
        $this->assertContains(shop_url('/').'#organization', $ids);
        $this->assertContains(shop_url('/').'#website', $ids);
    }

    public function test_the_english_page_keeps_the_hash_and_turns_the_addresses_into_english_paths(): void
    {
        $blocks = $this->blocks((string) $this->get('/en/')->assertOk()->getContent());
        $json = json_encode($blocks, JSON_UNESCAPED_SLASHES);

        $this->assertStringContainsString('"@id":"'.shop_url('/').'#website"', $json);
        $this->assertStringContainsString('"url":"'.shop_url('/en/').'"', $json);
        $this->assertStringContainsString(shop_url('/en/s'), $json);
    }

    public function test_the_category_page_has_a_breadcrumb_and_an_faq_and_the_whole_guide_is_in_the_html(): void
    {
        $html = (string) $this->get('/oda-kokusu/')->assertOk()->getContent();
        $types = collect($this->blocks($html))->pluck('@type')->all();

        $this->assertContains('BreadcrumbList', $types);
        $this->assertContains('FAQPage', $types);
        $this->assertStringContainsString('Oda Kokusu Rehberi', $html);
        $this->assertStringContainsString('Hangi Koku Size Göre?', $html);
    }

    public function test_the_robots_tag_follows_the_kind_of_the_address_and_personal_paths_stay_out_of_robots_txt(): void
    {
        $public = (string) $this->get('/oda-kokusu/')->assertOk()->getContent();
        $this->assertStringNotContainsString('<meta name="robots"', $public);

        $private = (string) $this->get('/giris/')->getContent();
        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $private);

        $this->get('/robots.txt')->assertOk()->assertSee('Disallow:', false);
    }

    public function test_the_strategy_note_and_the_llm_files_exist_next_to_the_structured_data(): void
    {
        $this->get('/llms.txt')->assertOk();
        $this->get('/llms-full.txt')->assertOk();
        $this->assertNotEmpty($this->blocks((string) $this->get('/')->getContent()));
    }

    public function test_an_amount_is_written_with_a_non_breaking_space_and_tl_never_the_lira_sign(): void
    {
        $text = Format::money(125000, true, 'tr');

        $this->assertMatchesRegularExpression('/^1\.250,00\x{00A0}TL$/u', $text);
        $this->assertStringNotContainsString('₺', $text);
        $this->assertSame([], array_values(array_filter(glob(resource_path('views/components/*.blade.php')), fn (string $file): bool => str_contains(file_get_contents($file), '₺'))));
    }

    public function test_the_robots_rule_is_one_for_every_bot_and_ai_crawlers_are_not_blocked(): void
    {
        $robots = (string) $this->get('/robots.txt')->assertOk()->getContent();

        $this->assertStringContainsString('User-agent: *', $robots);
        foreach (['GPTBot', 'ClaudeBot', 'PerplexityBot', 'CCBot', 'Google-Extended'] as $bot) {
            $this->assertStringNotContainsString("User-agent: {$bot}", $robots, $bot);
        }
    }
}
