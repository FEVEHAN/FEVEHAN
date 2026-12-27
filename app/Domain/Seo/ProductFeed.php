<?php

namespace App\Domain\Seo;

use App\Enums\Availability;
use App\Enums\ProductType;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Support\Format;
use App\Support\Localization\Locales;
use DateTimeInterface;
use XMLWriter;

/**
 * The product feed (docs/20-architecture/20-seo-geo.md › GEO): Google
 * Merchant Center's product data, one item per size (SKU), as RSS 2.0 with
 * g: fields (/feeds/products-tr.xml), the same fields as a comma-separated
 * text file (/feeds/products-tr.csv) and as JSON (/feeds/products-tr.json). Turkish and English text; prices in Turkish
 * lira (TRY) in both, VAT included.
 *
 * - Listed: published products on sale or on pre-order, in a language other
 *   than Turkish only those whose name is written in it
 *   (PublicAddresses::hasText). Products not yet
 *   orderable (upcoming), no longer made (discontinued) and the digital gift
 *   card (no fixed price, not a physical product) are left out.
 * - A product with more than one size is an item group (item_group_id) and
 *   each size links to its own preselected size (?size=medium).
 * - price is the price before a discount and sale_price the price paid
 *   when the size is discounted (compare_at_price, the lowest of the
 *   previous days); otherwise price alone.
 * - No GTIN or MPN: our own products (identifier_exists no).
 * - Shipping to Türkiye: the flat fee, free from the free-shipping
 *   threshold (config('shop.*')).
 */
final class ProductFeed
{
    public const NS_GOOGLE = 'http://base.google.com/ns/1.0';

    /** Google product taxonomy ids (taxonomy-with-ids.en-US.txt). */
    public const GOOGLE_CATEGORIES = [
        'candle' => 588,            // Home & Garden > Decor > Home Fragrances > Candles
        'reed_diffuser' => 592,     // Home & Garden > Decor > Home Fragrances
        'room_spray' => 3898,       // Home & Garden > Decor > Home Fragrances > Air Fresheners
        'incense' => 3686,          // Home & Garden > Decor > Home Fragrances > Incense
        'gift_set' => 592,          // Home & Garden > Decor > Home Fragrances
        'refill' => 5847,           // Home & Garden > Decor > Home Fragrances > Fragrance Oil
        'accessory' => 500121,      // Home & Garden > Decor > Home Fragrance Accessories
    ];

    /** Products whose kind is not already in their name get it ("Amber ve Sedir Kokulu Mum"). */
    private const NAMED_WITH_KIND = ['candle', 'reed_diffuser', 'room_spray', 'incense', 'refill'];

    private const MAX_TITLE = 150;

    private const MAX_DESCRIPTION = 5000;

    private const MAX_ADDITIONAL_IMAGES = 10;

    public function xml(string $locale): string
    {
        return SeoCache::remember("feed:{$locale}:xml", SeoCache::TTL, function () use ($locale): string {
            $xml = new XMLWriter;
            $xml->openMemory();
            $xml->setIndent(true);
            $xml->setIndentString('  ');
            $xml->startDocument('1.0', 'UTF-8');
            $xml->startElement('rss');
            $xml->writeAttribute('version', '2.0');
            $xml->writeAttribute('xmlns:g', self::NS_GOOGLE);
            $xml->startElement('channel');

            foreach ($this->channel($locale) as $name => $value) {
                $xml->writeElement($name, $value);
            }

            foreach ($this->items($locale) as $item) {
                $xml->startElement('item');

                foreach ($item as $field => $value) {
                    foreach (is_array($value) && array_is_list($value) ? $value : [$value] as $one) {
                        if (is_array($one)) {
                            $xml->startElement('g:'.$field);

                            foreach ($one as $part => $text) {
                                $xml->writeElement('g:'.$part, (string) $text);
                            }

                            $xml->endElement();
                        } else {
                            $xml->writeElement('g:'.$field, (string) $one);
                        }
                    }
                }

                $xml->endElement();
            }

            $xml->endElement();
            $xml->endElement();

            return $xml->outputMemory();
        });
    }

    public function json(string $locale): string
    {
        return SeoCache::remember("feed:{$locale}:json", SeoCache::TTL, fn (): string => json_encode(
            [...$this->channel($locale), 'language' => $locale, 'currency' => config('shop.currency'), 'items' => $this->items($locale)],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        )."\n");
    }

    /**
     * The same items as a Merchant Center text file with comma separators:
     * one header row, one row per item; several pictures are joined by commas
     * and a shipping line is written country:region:service:price.
     */
    public function csv(string $locale): string
    {
        return SeoCache::remember("feed:{$locale}:csv", SeoCache::TTL, function () use ($locale): string {
            $items = $this->items($locale);
            $columns = array_keys(array_merge(...($items === [] ? [['id' => '']] : $items)));
            $handle = fopen('php://temp', 'r+');

            fputcsv($handle, $columns, ',', '"', '');

            foreach ($items as $item) {
                fputcsv($handle, array_map(fn (string $column): string => $this->cell($column, $item[$column] ?? null), $columns), ',', '"', '');
            }

            rewind($handle);

            return (string) stream_get_contents($handle);
        });
    }

    /** One value of a text-file row. */
    private function cell(string $column, mixed $value): string
    {
        if ($column === 'shipping') {
            return collect((array) $value)
                ->map(fn (array $line): string => implode(':', [$line['country'] ?? '', '', $line['service'] ?? '', $line['price'] ?? '']))
                ->implode(',');
        }

        return is_array($value) ? implode(',', $value) : (string) $value;
    }

    /**
     * The feed's items: one per size of every listed product.
     *
     * @return list<array<string, string|int|list<string>|list<array<string, string>>>>
     */
    public function items(string $locale): array
    {
        return Locales::in($locale, function () use ($locale): array {
            $products = Product::query()
                ->published()
                ->whereIn('availability', [Availability::Available, Availability::Preorder])
                ->where('type', '!=', ProductType::GiftCard)
                ->with(['variants', 'images', 'category.parent'])
                ->orderBy('sort')
                ->orderBy('id')
                ->get();

            $items = [];

            foreach ($products as $product) {
                /* A language lists what is written in it (the sitemaps do the same): a product with no name there stays out of its feed. */
                if (! PublicAddresses::hasText($product, $locale)) {
                    continue;
                }

                foreach ($product->variants as $variant) {
                    $items[] = $this->item($product, $variant, $locale);
                }
            }

            return $items;
        });
    }

    /**
     * @return array<string, string>
     */
    private function channel(string $locale): array
    {
        return Locales::in($locale, fn (): array => [
            'title' => (string) config('shop.brand'),
            'link' => shop_url(parse_url(route('home'), PHP_URL_PATH) ?: '/'),
            'description' => __('Oda kokusu, mum ve tütsü. Kokulu mum, oda spreyi, çubuklu difüzör ve hediye setleri.'),
        ]);
    }

    /**
     * @return array<string, string|int|list<string>|list<array<string, string>>>
     */
    private function item(Product $product, ProductVariant $variant, string $locale): array
    {
        $grouped = $product->variants->count() > 1;
        $link = shop_url((string) parse_url(route('product', $product), PHP_URL_PATH));
        $images = $product->images->map(fn (ProductImage $image): string => $image->publicUrl())->values()->all();
        $discounted = $variant->compare_at_price !== null && $variant->compare_at_price > $variant->price;

        $item = [
            'id' => $variant->sku,
            'title' => $this->title($product, $grouped ? $variant : null),
            'description' => $this->description($product),
            'link' => $grouped ? $link.'?'.http_build_query(['size' => $variant->size_code ?? $variant->sku]) : $link,
        ];

        if ($images !== []) {
            $item['image_link'] = $images[0];
        }

        if (count($images) > 1) {
            $item['additional_image_link'] = array_slice($images, 1, self::MAX_ADDITIONAL_IMAGES);
        }

        $item['availability'] = $this->availability($product, $variant);

        if ($product->availability === Availability::Preorder && $product->available_at !== null) {
            $item['availability_date'] = $product->available_at->copy()->startOfDay()->format(DateTimeInterface::ATOM);
        }

        $item['price'] = self::price($discounted ? (int) $variant->compare_at_price : $variant->price);

        if ($discounted) {
            $item['sale_price'] = self::price($variant->price);
        }

        $item['brand'] = (string) config('shop.brand');
        $item['identifier_exists'] = 'no';
        $item['condition'] = 'new';

        if (isset(self::GOOGLE_CATEGORIES[$product->type->value])) {
            $item['google_product_category'] = self::GOOGLE_CATEGORIES[$product->type->value];
        }

        $item['product_type'] = $this->productType($product);

        if ($grouped) {
            $item['item_group_id'] = 'P'.$product->id;
            $item['size'] = (string) $variant->name;
        }

        if ($variant->weight_grams !== null) {
            $item['shipping_weight'] = $variant->weight_grams.' g';
        }

        $item['shipping'] = [[
            'country' => 'TR',
            'service' => __('Kargo'),
            'price' => self::price($variant->price >= (int) config('shop.free_shipping') ? 0 : (int) config('shop.shipping_fee')),
        ]];

        return $item;
    }

    /** "1250.00 TRY": Merchant Center's price, from kuruş. */
    public static function price(int $minor): string
    {
        return sprintf('%d.%02d %s', intdiv($minor, 100), $minor % 100, config('shop.currency'));
    }

    private function title(Product $product, ?ProductVariant $variant): string
    {
        $title = (string) $product->name;
        $kind = $product->kind_label;

        if (in_array($product->type->value, self::NAMED_WITH_KIND, true) && ! str_contains(Format::lower($title), Format::lower($kind))) {
            $title .= ' '.$kind;
        }

        if ($variant !== null && filled($variant->name)) {
            $title .= ', '.$variant->name;
        }

        return mb_substr($title, 0, self::MAX_TITLE);
    }

    private function description(Product $product): string
    {
        $text = implode("\n\n", $product->description_paragraphs) ?: (string) ($product->summary_text ?: $product->notes_summary);

        return mb_substr(trim($text), 0, self::MAX_DESCRIPTION);
    }

    private function availability(Product $product, ProductVariant $variant): string
    {
        if ($product->availability === Availability::Preorder) {
            return 'preorder';
        }

        return $variant->is_sold_out ? 'out_of_stock' : 'in_stock';
    }

    /** Our own category path: "Mum > Kokulu Mum"; the kind when there is no category. */
    private function productType(Product $product): string
    {
        $path = [];
        $category = $product->category;

        while ($category instanceof Category) {
            array_unshift($path, (string) $category->name);
            $category = $category->parent_id !== null ? $category->parent : null;
        }

        return $path !== [] ? implode(' > ', $path) : $product->kind_label;
    }
}
