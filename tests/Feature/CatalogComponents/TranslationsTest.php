<?php

namespace Tests\Feature\CatalogComponents;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Every text the catalog components translate has its English in
 * lang/en.json.
 */
class TranslationsTest extends TestCase
{
    private const COMPONENTS = [
        'rating', 'price', 'wishlist-button', 'stock-alert-link', 'product-card', 'product-grid',
        'product-card-skeleton', 'scroller', 'scroller-controls', 'meter', 'scent-notes', 'spec-grid', 'gallery',
        'lightbox', 'reviews', 'bundle', 'purchase-options', 'collection-card', 'collection-grid', 'family-tile',
        'spotlight', 'hero-slider', 'facets', 'facets/toolbar', 'search-panel', 'search-panel/row', 'gift-card-visual',
        'gift-card-view', 'campaign-card', 'coupon', 'buy-box', 'product/care-list', 'product/safety-note',
        'product/hazard', 'product/size-guide', 'product/layering', 'product/questions', 'product/delivery-promise',
        'product/sticky-buy',
    ];

    /** @return array<string, true> */
    private function usedKeys(): array
    {
        $keys = [];

        foreach (self::COMPONENTS as $component) {
            $source = File::get(resource_path("views/components/{$component}.blade.php"));
            preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/", $source, $matches);

            foreach ($matches[1] as $key) {
                $keys[stripslashes($key)] = true;
            }
        }

        return $keys;
    }

    /** @return array<string, string> */
    private function translations(string $path): array
    {
        $lines = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($lines, "{$path} is a JSON object.");

        return $lines;
    }

    public function test_every_text_has_its_english(): void
    {
        $known = $this->translations(lang_path('en.json'));
        $missing = array_keys(array_diff_key($this->usedKeys(), $known));

        $this->assertSame([], $missing, 'Texts without English: '.implode(' | ', $missing));
    }
}
