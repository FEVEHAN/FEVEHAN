<?php

namespace Tests\Feature\Pages\Legal;

use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The legal pages (design-system/src/pages_legal.py): the shop's settings
 * and the legal texts as ContentSeeder writes them, without the Vite
 * manifest, Turkish by default.
 */
abstract class LegalPageTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
        $this->seed([SettingsSeeder::class, ContentSeeder::class]);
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

    /** A text in the given language, the way the page writes it. */
    protected function translated(string $locale, string $key, array $replace = []): string
    {
        return __($key, $replace, $locale);
    }
}
