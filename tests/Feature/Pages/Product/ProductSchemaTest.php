<?php

namespace Tests\Feature\Pages\Product;

use PHPUnit\Framework\Attributes\DataProvider;

class ProductSchemaTest extends ProductPageTestCase
{
    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['tr' => ['tr'], 'en' => ['en']];
    }

    /**
     * The structured data Google reads for a product.
     *
     * @return array<string, mixed>
     */
    private function productSchema(string $slug, string $locale): array
    {
        $graphs = $this->jsonLd($this->get($this->productUrl($slug, $locale))->assertOk());
        $products = array_values(array_filter($graphs, fn (array $graph): bool => in_array($graph['@type'] ?? null, ['Product', 'ProductGroup'], true)));

        $this->assertCount(1, $products);

        return $products[0];
    }

    /**
     * The offer of a single product, or of the first size of a group.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function offerOf(array $schema): array
    {
        return $schema['offers'] ?? $schema['hasVariant'][0]['offers'];
    }

    #[DataProvider('locales')]
    public function test_the_product_carries_its_offer_rating_and_reviews(string $locale): void
    {
        $product = $this->product('amber-ve-sedir');
        $schema = $this->productSchema('amber-ve-sedir', $locale);

        $this->assertSame($product->translate('name', $locale), $schema['name']);
        $this->assertSame(config('shop.brand'), $schema['brand']['name']);
        $this->assertNotEmpty($schema['image']);
        $this->assertStringStartsWith('https://', $schema['image'][0]);

        $this->assertSame('AggregateRating', $schema['aggregateRating']['@type']);
        $this->assertSame((int) $product->rating_count, $schema['aggregateRating']['reviewCount']);
        $this->assertSame('Review', $schema['review'][0]['@type']);
        $this->assertSame(5, $schema['review'][0]['reviewRating']['bestRating']);

        $this->assertSame('ProductGroup', $schema['@type'], 'Birden çok boyu olan ürün bir ürün grubudur.');
        $this->assertSame(['https://schema.org/size'], $schema['variesBy']);
        $this->assertArrayNotHasKey('offers', $schema);
        $this->assertGreaterThan(1, count($schema['hasVariant']));

        foreach ($schema['hasVariant'] as $variant) {
            $this->assertSame('Product', $variant['@type']);
            $this->assertNotEmpty($variant['sku']);
            $this->assertSame('Offer', $variant['offers']['@type']);
        }

        $offer = collect($schema['hasVariant'])->pluck('offers')->firstWhere('price', '1250.00');
        $this->assertSame('Offer', $offer['@type']);
        $this->assertSame('TRY', $offer['priceCurrency']);
        $this->assertSame('1250.00', $offer['price']);
        $this->assertSame('https://schema.org/InStock', $offer['availability']);
        $this->assertStringStartsWith('https://', $offer['url']);
        $this->assertSame(parse_url($this->productUrl('amber-ve-sedir', $locale), PHP_URL_PATH), parse_url($offer['url'], PHP_URL_PATH));
        $this->assertSame('MerchantReturnPolicy', $offer['hasMerchantReturnPolicy']['@type']);
        $this->assertSame('https://schema.org/FreeReturn', $offer['hasMerchantReturnPolicy']['returnFees']);
        $this->assertSame('OfferShippingDetails', $offer['shippingDetails']['@type']);
        $this->assertSame('TR', $offer['shippingDetails']['shippingDestination']['addressCountry']);
        $this->assertSame('ShippingDeliveryTime', $offer['shippingDetails']['deliveryTime']['@type']);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function availability(): array
    {
        return [
            'sold out' => ['sabun-cicegi', 'https://schema.org/OutOfStock'],
            'pre-order' => ['kis-bahcesi', 'https://schema.org/PreOrder'],
            'upcoming' => ['ilk-kar', 'https://schema.org/OutOfStock'],
            'discontinued' => ['pembe-biber', 'https://schema.org/Discontinued'],
        ];
    }

    #[DataProvider('availability')]
    public function test_the_offer_tells_each_states_availability(string $slug, string $availability): void
    {
        $this->assertSame($availability, $this->offerOf($this->productSchema($slug, 'tr'))['availability']);
        $this->assertSame($availability, $this->offerOf($this->productSchema($slug, 'en'))['availability']);
    }

    public function test_a_discounted_size_carries_its_old_price_as_the_strikethrough_price(): void
    {
        $variant = $this->product('amber-ve-sedir')->variants->first();
        $variant->update(['compare_at_price' => $variant->price + 20000]);
        $schema = $this->productSchema('amber-ve-sedir', 'tr');
        $specification = $this->offerOf($schema)['priceSpecification'];

        $this->assertSame('https://schema.org/StrikethroughPrice', $specification['priceType']);
        $this->assertSame(number_format(($variant->price + 20000) / 100, 2, '.', ''), $specification['price']);
        $this->assertSame('TRY', $specification['priceCurrency']);

        $variant->update(['compare_at_price' => null]);

        $this->assertArrayNotHasKey('priceSpecification', $this->offerOf($this->productSchema('amber-ve-sedir', 'tr')));
    }

    public function test_a_product_with_nothing_written_yet_still_has_a_meta_description(): void
    {
        $product = $this->product('amber-ve-sedir');
        $product->update(['notes_summary' => [], 'summary' => [], 'seo_description' => [], 'description' => []]);

        $response = $this->get($this->productUrl('amber-ve-sedir'))->assertOk();

        $this->assertMatchesRegularExpression('/<meta name="description" content="Amber ve Sedir\.[^"]+">/u', $response->getContent());
    }

    public function test_a_waiting_product_says_when_it_arrives(): void
    {
        $product = $this->product('kis-bahcesi');

        $this->assertSame($product->available_at?->toDateString(), $this->offerOf($this->productSchema('kis-bahcesi', 'tr'))['availabilityStarts']);
    }

    #[DataProvider('locales')]
    public function test_the_breadcrumb_is_structured_too(string $locale): void
    {
        $graphs = $this->jsonLd($this->get($this->productUrl('amber-ve-sedir', $locale))->assertOk());
        $lists = array_values(array_filter($graphs, fn (array $graph): bool => ($graph['@type'] ?? null) === 'BreadcrumbList'));

        $this->assertCount(1, $lists);
        $names = array_column($lists[0]['itemListElement'], 'name');
        $this->assertSame($this->product('amber-ve-sedir')->translate('name', $locale), end($names));
        $this->assertSame(__('Ana Sayfa', [], $locale), $names[0]);
    }
}
