<?php

namespace Tests\Feature\Pages\Services;

use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The services and programmes pages (design-system/src/pages_services.py and
 * gift wrapping): the shop as the design system shows it, without the Vite
 * manifest, Turkish by default.
 */
abstract class ServicesPageTestCase extends TestCase
{
    use RefreshDatabase;

    /** Seed the catalogue, the settings and the content before each test. */
    protected bool $seedShop = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');

        if ($this->seedShop) {
            $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
        }
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    /** The page's <title> as the layout writes it. */
    protected function assertTitle(TestResponse $response, string $title): TestResponse
    {
        return $response->assertSee('<title>'.e($title).' · '.config('shop.brand').'</title>', false);
    }
}
