<?php

namespace Tests\Feature\Pages\Catalog;

use App\Models\Category;
use App\Support\Localization\Locales;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The catalogue's pages (home, categories, scents, search): the shop as
 * the design system shows it, without the Vite manifest, Turkish by
 * default.
 */
abstract class CatalogPageTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
        Locales::reset();

        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
    }

    protected function tearDown(): void
    {
        Locales::reset();

        parent::tearDown();
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);
        $path = (string) parse_url((string) $uri, PHP_URL_PATH);

        if (str_ends_with($path, '/') && ! str_contains($url, '?')) {
            return str_ends_with($url, '/') ? $url : $url.'/';
        }

        if (str_ends_with($path, '/') && str_contains($url, '?')) {
            [$address, $query] = explode('?', $url, 2);

            return rtrim($address, '/').'/?'.$query;
        }

        return $url;
    }

    /** The page's <title> as the layout writes it. */
    protected function assertTitle(TestResponse $response, string $title): TestResponse
    {
        return $response->assertSee('<title>'.e($title).' · '.config('shop.brand').'</title>', false);
    }

    /** A category by its Turkish slug. */
    protected function category(string $slug): Category
    {
        return Category::query()->whereSlug($slug, 'tr')->firstOrFail();
    }

    /** An address in English. */
    protected function english(callable $url): string
    {
        return Locales::in('en', $url);
    }
}
