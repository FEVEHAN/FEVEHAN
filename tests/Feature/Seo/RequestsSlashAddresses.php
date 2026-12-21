<?php

namespace Tests\Feature\Seo;

use App\Support\Localization\Locales;

/**
 * Storefront addresses end with a slash; the test client would trim it and
 * meet EnsureTrailingSlash's 301. The language is reset after each test.
 */
trait RequestsSlashAddresses
{
    protected function tearDown(): void
    {
        Locales::reset();

        parent::tearDown();
    }

    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        if (! str_ends_with((string) parse_url((string) $uri, PHP_URL_PATH), '/')) {
            return $url;
        }

        [$address, $query] = array_pad(explode('?', $url, 2), 2, null);

        return rtrim($address, '/').'/'.($query !== null ? '?'.$query : '');
    }
}
