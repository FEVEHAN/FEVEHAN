<?php

namespace Tests\Feature\Seo;

use App\Domain\Seo\SeoCache;
use App\Domain\Seo\Sitemap;
use App\Enums\ProductStatus;
use App\Models\BlogPost;
use App\Models\Page;
use App\Models\Product;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use DateTimeInterface;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Each language's sitemap with the seed data: its index (/sitemap.xml,
 * /en/sitemap.xml) and the files of its groups; public pages only, product
 * photos, lastmod from the records; rebuilt when a record changes.
 */
class SitemapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SeoCache::listen();
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
    }

    public function test_each_language_has_its_own_index_under_its_own_prefix(): void
    {
        $files = [
            '/sitemap.xml' => ['sitemap-pages.xml', 'sitemap-products.xml', 'sitemap-product-categories.xml', 'sitemap-scents.xml', 'sitemap-scent-collections.xml', 'sitemap-notes.xml', 'sitemap-blog-posts.xml', 'sitemap-blog-categories.xml', 'sitemap-blog-authors.xml', 'sitemap-services.xml', 'sitemap-corporate.xml', 'sitemap-stockists.xml', 'sitemap-help.xml', 'sitemap-contracts.xml', 'sitemap-policies.xml'],
            '/en/sitemap.xml' => ['en/sitemap-pages.xml', 'en/sitemap-products.xml', 'en/sitemap-product-categories.xml', 'en/sitemap-scents.xml', 'en/sitemap-scent-collections.xml', 'en/sitemap-notes.xml', 'en/sitemap-blog-posts.xml', 'en/sitemap-blog-categories.xml', 'en/sitemap-blog-authors.xml', 'en/sitemap-services.xml', 'en/sitemap-corporate.xml', 'en/sitemap-stockists.xml', 'en/sitemap-help.xml', 'en/sitemap-contracts.xml', 'en/sitemap-policies.xml'],
        ];

        foreach ($files as $address => $expected) {
            $response = $this->get($address);

            $response->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8');

            $xpath = $this->xpath($response->getContent());

            $this->assertSame('sitemapindex', $xpath->document->documentElement->localName);
            $this->assertSame(array_map('shop_url', $expected), $this->texts($xpath, '//s:sitemap/s:loc'));
            $this->assertNotEmpty($this->texts($xpath, '//s:sitemap/s:lastmod'));
        }
    }

    public function test_a_languages_index_names_no_file_of_another_language(): void
    {
        $turkish = $this->texts($this->xpath($this->get('/sitemap.xml')->assertOk()->getContent()), '//s:sitemap/s:loc');
        $english = $this->texts($this->xpath($this->get('/en/sitemap.xml')->assertOk()->getContent()), '//s:sitemap/s:loc');

        $this->assertSame([], array_filter($turkish, fn (string $loc): bool => str_starts_with($loc, shop_url('en/'))), 'no English file in the Turkish index');
        $this->assertSame([], array_filter($english, fn (string $loc): bool => ! str_starts_with($loc, shop_url('en/'))), 'only English files in the English index');
        $this->assertSame([], array_intersect($turkish, $english));
    }

    public function test_every_file_holds_only_its_own_group_and_language(): void
    {
        $products = $this->texts($this->xpath($this->get('/sitemap-products.xml')->assertOk()->getContent()), '//s:url/s:loc');
        $english = $this->texts($this->xpath($this->get('/en/sitemap-products.xml')->assertOk()->getContent()), '//s:url/s:loc');

        $this->assertContains(shop_url('amber-ve-sedir/'), $products);
        $this->assertNotContains(shop_url('hakkimizda/'), $products, 'a page is not in the products file');
        $this->assertSame([], array_filter($products, fn (string $loc): bool => str_contains($loc, '/en/')), 'no English address in the Turkish file');
        $this->assertContains(shop_url('en/amber-and-cedar/'), $english);
        $this->assertSame([], array_filter($english, fn (string $loc): bool => ! str_starts_with($loc, shop_url('en/'))), 'only English addresses in the English file');
    }

    public function test_unknown_files_and_the_old_per_language_indexes(): void
    {
        $this->get('/sitemap-nothing.xml')->assertNotFound();
        $this->get('/sitemap-products-2.xml')->assertNotFound();
        $this->get('/sitemap-products-1.xml')->assertNotFound();
        $this->get('/de/sitemap.xml')->assertNotFound();

        /* The indexes that listed a language's files from the root are gone: a language's index is sitemap.xml under its prefix. */
        $this->get('/sitemap-tr.xml')->assertNotFound();
        $this->get('/sitemap-en.xml')->assertNotFound();
    }

    public function test_a_group_is_split_when_it_is_long(): void
    {
        $this->assertSame('products', Sitemap::groupOf('product:1'));
        $this->assertSame('blog-posts', Sitemap::groupOf('blog-post:1'));
        $this->assertSame('notes', Sitemap::groupOf('scent-note:1'));
        $this->assertSame('help', Sitemap::groupOf('contact'));
        $this->assertSame('sitemap-products-2.xml', Sitemap::path('tr', 'products', 2));
        $this->assertSame('en/sitemap-blog-posts.xml', Sitemap::path('en', 'blog-posts'));
    }

    public function test_the_turkish_sitemap_lists_the_public_pages_with_their_languages(): void
    {
        $this->get('/sitemap-pages.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8');

        $locs = $this->locsOf('tr');

        $this->assertSame(shop_url('/'), $locs[0], 'the home page comes first');

        foreach ([
            '/', '/hakkimizda/', '/iletisim/', '/sikca-sorulanlar/', '/mesafeli-satis-sozlesmesi/', '/kampanyalar/',
            '/oda-kokusu/', '/mum/', '/amber-ve-sedir/', '/hediye-karti/', '/pembe-biber/',
            '/amber-ve-sedir-kokusu/', '/notalar/', '/sedir/', '/blog/', '/blog/mumunuz-neden-tunel-yapiyor/',
            '/blog/bakim/', '/blog/atolye-ekibi/',
        ] as $path) {
            $this->assertContains(shop_url($path), $locs, "{$path} is public");
        }

        foreach (['/sepet/', '/odeme/', '/hesabim/', '/arama/', '/giris/', '/favoriler/', '/koku-bulucu/sonuc/', '/bulten/onay/', '/cevrimdisi/', '/kampanyalar/yilbasi-2025/', '/kampanyalar/kis-kokularinda-15/'] as $path) {
            $this->assertNotContains(shop_url($path), $locs, "{$path} is not in the sitemap");
        }

        $this->assertSame([], array_filter($locs, fn (string $loc): bool => str_starts_with($loc, shop_url('en/'))), 'English addresses are in the /en/ files');
        $this->assertSame(count($locs), count(array_unique($locs)), 'each address once');
    }

    public function test_a_product_has_its_languages_lastmod_and_photos(): void
    {
        $product = Product::query()->whereSlug('amber-ve-sedir', 'tr')->with('images')->firstOrFail();
        $xpath = $this->xpath($this->get('/sitemap-products.xml')->getContent());
        $url = '//s:url[s:loc="'.shop_url('amber-ve-sedir/').'"]';

        $this->assertSame([$product->updated_at->format(DateTimeInterface::ATOM)], $this->texts($xpath, $url.'/s:lastmod'));
        $this->assertSame([], $this->texts($xpath, $url.'/x:link'), 'no other language inside a language file');
        $this->assertNotEmpty($product->images);
        $this->assertSame(
            $product->images->map(fn ($image): string => shop_url($image->path))->all(),
            $this->texts($xpath, $url.'/i:image/i:loc'),
        );
    }

    public function test_a_legal_page_has_the_lastmod_of_its_text(): void
    {
        $page = Page::query()->where('key', 'privacy')->firstOrFail();
        $xpath = $this->xpath($this->get('/sitemap-policies.xml')->getContent());

        $this->assertSame(
            [$page->updated_at->format(DateTimeInterface::ATOM)],
            $this->texts($xpath, '//s:url[s:loc="'.shop_url('kvkk-aydinlatma-metni/').'"]/s:lastmod'),
        );
    }

    public function test_the_english_sitemap_lists_the_english_addresses(): void
    {
        $xpath = $this->xpath($this->get('/en/sitemap-scents.xml')->getContent());
        $locs = $this->locsOf('en');

        $this->assertSame(shop_url('en/'), $locs[0]);

        foreach (['/en/about/', '/en/candles/', '/en/amber-and-cedar/', '/en/cedar/', '/en/blog/why-your-candle-tunnels/'] as $path) {
            $this->assertContains(shop_url($path), $locs, "{$path} is public");
        }

        foreach ($locs as $loc) {
            $this->assertStringStartsWith(shop_url('en/'), $loc);
        }
    }

    public function test_the_home_page_is_listed_once_and_the_removed_shop_addresses_are_not(): void
    {
        foreach (['tr' => ['', 'magaza/'], 'en' => ['en/', 'en/shop/']] as $locale => [$home, $removed]) {
            $locs = $this->locsOf($locale);

            $this->assertCount(1, array_keys($locs, shop_url($home), true));
            $this->assertNotContains(shop_url($removed), $locs);
        }
    }

    public function test_a_route_without_a_name_stays_out_when_the_routes_are_cached(): void
    {
        /* Another address of a page that is listed under its own: a public route without a name. */
        $other = Route::get('ikinci-adres', fn (): string => '')->kind('public');
        $other->action['storefront'] = true;

        /* What "php artisan route:cache" does to a route without a name: it names it "generated::…". */
        Route::getRoutes()->compile();

        $this->assertStringStartsWith('generated::', (string) $other->getName());
        $this->assertNotContains(shop_url('ikinci-adres/'), $this->locsOf('tr'));
        $this->assertStringNotContainsString(shop_url('ikinci-adres/'), $this->get('/llms.txt')->assertOk()->getContent());
    }

    public function test_drafts_and_future_posts_are_left_out(): void
    {
        $post = BlogPost::query()->latestPublished()->firstOrFail();
        $post->update(['published_at' => now()->addWeek()]);
        Product::query()->whereSlug('yesil-incir', 'tr')->firstOrFail()->update(['status' => ProductStatus::Draft]);

        $locs = $this->locsOf('tr');

        $this->assertNotContains(shop_url('yesil-incir/'), $locs);
        $this->assertNotContains(shop_url('blog/'.$post->slugFor('tr').'/'), $locs);
    }

    public function test_the_sitemap_is_built_again_when_a_record_changes(): void
    {
        $this->assertStringContainsString(shop_url('yesil-incir/'), $this->get('/sitemap-products.xml')->getContent());

        Product::query()->whereSlug('yesil-incir', 'tr')->firstOrFail()->update(['status' => ProductStatus::Draft]);

        $this->assertStringNotContainsString(shop_url('yesil-incir/'), $this->get('/sitemap-products.xml')->getContent());
    }

    public function test_an_unchanged_sitemap_answers_not_modified(): void
    {
        $etag = $this->get('/sitemap-pages.xml')->assertHeader('Cache-Control', 'max-age=0, public')->headers->get('ETag');

        $this->get('/sitemap-pages.xml', ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_a_record_without_text_in_a_language_is_not_in_that_languages_files(): void
    {
        $product = Product::query()->whereSlug('amber-ve-sedir', 'tr')->firstOrFail();
        $product->update(['name' => ['tr' => $product->getTranslations('name')['tr']]]);

        $this->assertNotContains(shop_url('en/amber-and-cedar/'), $this->locsOf('en'));
        $this->assertContains(shop_url('amber-ve-sedir/'), $this->locsOf('tr'));
    }

    /** Every address a language's files list, group by group. @return list<string> */
    private function locsOf(string $locale): array
    {
        $prefix = $locale === 'tr' ? '' : $locale.'/';
        $locs = [];

        foreach (array_keys(Sitemap::GROUPS) as $group) {
            $locs = [...$locs, ...$this->texts($this->xpath($this->get('/'.$prefix.'sitemap-'.$group.'.xml')->assertOk()->getContent()), '//s:url/s:loc')];
        }

        return $locs;
    }

    private function xpath(string $xml): DOMXPath
    {
        $document = new DOMDocument;
        $this->assertTrue($document->loadXML($xml), 'well-formed XML');

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xpath->registerNamespace('x', 'http://www.w3.org/1999/xhtml');
        $xpath->registerNamespace('i', 'http://www.google.com/schemas/sitemap-image/1.1');

        return $xpath;
    }

    /** @return list<string> */
    private function texts(DOMXPath $xpath, string $query): array
    {
        $texts = [];

        foreach ($xpath->query($query) ?: [] as $node) {
            $texts[] = $node->textContent;
        }

        return $texts;
    }
}
