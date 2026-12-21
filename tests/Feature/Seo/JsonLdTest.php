<?php

namespace Tests\Feature\Seo;

use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Structured data of the public pages with the seed data
 * (docs/20-architecture/20-seo-geo.md › SEO): every JSON-LD block is valid
 * JSON on schema.org, the blocks are the design system template's
 * (Organization + WebSite on the home page, BreadcrumbList + CollectionPage
 * + FAQPage on a category, BreadcrumbList + Product …) and every type the
 * template uses inside them is there (Offer, AggregateRating, Question …).
 */
class JsonLdTest extends TestCase
{
    use RefreshDatabase;
    use RequestsSlashAddresses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function pages(): array
    {
        return [
            'home' => ['/', 'home'],
            'home (en)' => ['/en/', 'en/home'],
            'category' => ['/oda-kokusu/', 'collection'],
            'category (en)' => ['/en/room-fragrance/', 'en/collection'],
            'product' => ['/amber-ve-sedir/', 'product'],
            'product (en)' => ['/en/amber-and-cedar/', 'en/product'],
            'scent note' => ['/sedir/', 'scent-note'],
            'scent note (en)' => ['/en/cedar/', 'en/scent-note'],
            'blog post' => ['/blog/mumunuz-neden-tunel-yapiyor/', 'article'],
            'blog post (en)' => ['/en/blog/why-your-candle-tunnels/', 'en/article'],
            'faq' => ['/sikca-sorulanlar/', 'faq'],
            'faq (en)' => ['/en/faq/', 'en/faq'],
        ];
    }

    #[DataProvider('pages')]
    public function test_the_structured_data_is_valid_and_of_the_templates_types(string $path, string $template): void
    {
        $response = $this->get($path);

        $response->assertOk();

        $page = $this->blocks((string) $response->getContent());
        $design = $this->blocks((string) file_get_contents(dirname(__DIR__, 4)."/design-system/templates/{$template}.html"));

        $this->assertNotSame([], $page, "{$path} has structured data");

        foreach ($page as $block) {
            $this->assertSame('https://schema.org', $block['@context'] ?? null, "{$path}: every block names schema.org");
        }

        $this->assertSame($this->topTypes($design), $this->topTypes($page), "{$path}: the template's blocks");

        $missing = array_diff($this->allTypes($design), $this->allTypes($page));
        $this->assertSame([], array_values($missing), "{$path}: types of the template missing on the page");
    }

    /**
     * The decoded JSON-LD blocks of a page; invalid JSON fails the test.
     *
     * @return list<array<string, mixed>>
     */
    private function blocks(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $matches);

        return array_map(fn (string $json): array => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $matches[1]);
    }

    /**
     * Each block's own type (a @graph: its members' types), sorted.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<string>
     */
    private function topTypes(array $blocks): array
    {
        $types = [];

        foreach ($blocks as $block) {
            $types[] = isset($block['@graph'])
                ? implode('+', array_map(fn (array $node): string => (string) ($node['@type'] ?? ''), $block['@graph']))
                : (string) ($block['@type'] ?? '');
        }

        sort($types);

        return $types;
    }

    /**
     * Every @type anywhere in the blocks.
     *
     * @param  array<mixed>  $node
     * @return list<string>
     */
    private function allTypes(array $node): array
    {
        $types = [];

        array_walk_recursive($node, function (mixed $value, int|string $key) use (&$types): void {
            if ($key === '@type' && is_string($value)) {
                $types[] = $value;
            }
        });

        $types = array_values(array_unique($types));
        sort($types);

        return $types;
    }
}
