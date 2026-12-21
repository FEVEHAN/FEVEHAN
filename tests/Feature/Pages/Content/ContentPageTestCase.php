<?php

namespace Tests\Feature\Pages\Content;

use Database\Seeders\BlogDetailsSeeder;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The blog, company and help pages (design-system/src/pages_content.py and
 * pages_info.py): the shop as the design system shows it, without the Vite
 * manifest, Turkish by default.
 */
abstract class ContentPageTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');

        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class, BlogDetailsSeeder::class]);
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    /** The next requests come from the same browser: the session cookie the response set goes back. */
    protected function keepSession(TestResponse $response): TestResponse
    {
        $name = (string) config('session.cookie');
        $cookie = $response->getCookie($name);

        if ($cookie !== null) {
            $this->withCookie($name, (string) $cookie->getValue());
        }

        return $response;
    }

    /** The page's <title> as the layout writes it. */
    protected function assertTitle(TestResponse $response, string $title): TestResponse
    {
        return $response->assertSee('<title>'.e($title).' · '.config('shop.brand').'</title>', false);
    }
}
