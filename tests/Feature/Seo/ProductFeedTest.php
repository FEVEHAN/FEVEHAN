<?php

namespace Tests\Feature\Seo;

use App\Domain\Seo\SeoCache;
use App\Enums\Availability;
use App\Enums\ProductType;
use App\Models\Product;
use App\Models\ProductVariant;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SettingsSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The product feed (Google Merchant RSS 2.0 and JSON, Turkish and English)
 * with the seed catalogue.
 */
class ProductFeedTest extends TestCase
{
    use RefreshDatabase;

    private const G = 'http://base.google.com/ns/1.0';

    protected function setUp(): void
    {
        parent::setUp();

        SeoCache::listen();
        $this->seed([SettingsSeeder::class, CatalogSeeder::class]);
    }

    public function test_the_xml_feed_is_merchant_rss_with_one_item_per_size(): void
    {
        $response = $this->get('/feeds/products-tr.xml');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=utf-8')
            ->assertHeader('Content-Language', 'tr')
            ->assertHeader('X-Robots-Tag', 'noindex');

        $xpath = $this->xpath($response->getContent());

        $this->assertSame('rss', $xpath->document->documentElement->localName);
        $this->assertSame('2.0', $xpath->document->documentElement->getAttribute('version'));
        $this->assertSame(config('shop.brand'), $this->text($xpath, '/rss/channel/title'));
        $this->assertSame(shop_url('/'), $this->text($xpath, '/rss/channel/link'));

        $expected = ProductVariant::query()
            ->whereHas('product', fn ($query) => $query->published()
                ->whereIn('availability', [Availability::Available, Availability::Preorder])
                ->where('type', '!=', ProductType::GiftCard))
            ->pluck('sku')
            ->sort()
            ->values()
            ->all();
        $ids = $this->texts($xpath, '//item/g:id');
        sort($ids);

        $this->assertSame($expected, $ids);
        $this->assertNotContains('HK-DIJITAL', $ids, 'the digital gift card has no fixed price');
        $this->assertNotContains('SPR-ILK-100', $ids, 'an upcoming product cannot be ordered yet');
        $this->assertNotContains('MUM-PBB-090', $ids, 'a discontinued product is no longer sold');
    }

    public function test_a_size_of_a_product_carries_every_merchant_field(): void
    {
        $xpath = $this->xpath($this->get('/feeds/products-tr.xml')->getContent());
        $item = $this->item($xpath, 'MUM-AMB-220');

        $this->assertSame([
            'id' => 'MUM-AMB-220',
            'title' => 'Amber ve Sedir Kokulu Mum, 220 g',
            'link' => shop_url('amber-ve-sedir/').'?size=medium',
            'image_link' => shop_url('assets/media/amber-ve-sedir-1.png'),
            'availability' => 'in_stock',
            'price' => '1250.00 TRY',
            'brand' => config('shop.brand'),
            'identifier_exists' => 'no',
            'condition' => 'new',
            'google_product_category' => '588',
            'product_type' => 'Mum',
            'item_group_id' => 'P1',
            'size' => '220 g',
            'shipping_weight' => '550 g',
        ], array_diff_key($item, array_flip(['description', 'shipping'])));

        $this->assertStringStartsWith('Amber ve Sedir, soğuk akşamlar için tasarlandı', $item['description']);
        $this->assertSame(['TR', 'Kargo', '79.90 TRY'], $this->texts($xpath, '//item[g:id="MUM-AMB-220"]/g:shipping/*'));
        $this->assertSame(['TR', 'Kargo', '0.00 TRY'], $this->texts($xpath, '//item[g:id="MUM-AMB-450"]/g:shipping/*'), 'free shipping from the threshold');
    }

    public function test_a_size_without_a_code_is_linked_by_its_stock_code(): void
    {
        ProductVariant::query()->where('sku', 'MUM-AMB-220')->update(['size_code' => null]);
        SeoCache::flush();

        $item = $this->item($this->xpath($this->get('/feeds/products-tr.xml')->getContent()), 'MUM-AMB-220');

        $this->assertSame(shop_url('amber-ve-sedir/').'?size=MUM-AMB-220', $item['link']);
    }

    public function test_stock_discounts_and_pre_orders(): void
    {
        $xpath = $this->xpath($this->get('/feeds/products-tr.xml')->getContent());

        $this->assertSame('out_of_stock', $this->item($xpath, 'MUM-AMB-450')['availability']);

        $discounted = $this->item($xpath, 'MUM-SIY-220');
        $this->assertSame('1250.00 TRY', $discounted['price']);
        $this->assertSame('1050.00 TRY', $discounted['sale_price']);

        $preorder = $this->item($xpath, 'MUM-KIS-220');
        $product = Product::query()->whereSlug('kis-bahcesi', 'tr')->firstOrFail();
        $this->assertSame('preorder', $preorder['availability']);
        $this->assertSame($product->available_at->copy()->startOfDay()->toAtomString(), $preorder['availability_date']);

        $single = $this->item($xpath, 'SPR-BAL-100');
        $this->assertSame(shop_url('bal-ve-vanilya/'), $single['link'], 'one size: the product page itself');
        $this->assertArrayNotHasKey('item_group_id', $single);
        $this->assertArrayNotHasKey('sale_price', $single);
        $this->assertSame('Bal ve Vanilya Oda Spreyi', $single['title']);
        $this->assertSame('Amber Oda Kokusu', $this->item($xpath, 'ODA-AOK-250')['title'], 'the kind is not repeated');
    }

    public function test_the_english_feed_has_english_text_and_addresses_in_lira(): void
    {
        $xpath = $this->xpath($this->get('/feeds/products-en.xml')->getContent());
        $item = $this->item($xpath, 'MUM-AMB-220');

        $this->assertSame('Amber and Cedar Scented Candle, 220 g', $item['title']);
        $this->assertSame(shop_url('en/amber-and-cedar/').'?size=medium', $item['link']);
        $this->assertSame('1250.00 TRY', $item['price']);
        $category = Product::query()->whereSlug('amber-ve-sedir', 'tr')->with('category.parent')->firstOrFail()->category;
        $this->assertSame($category->translate('name', 'en'), $item['product_type']);
        $this->assertSame('Candles', $item['product_type']);
        $this->assertSame(shop_url('en/'), $this->text($xpath, '/rss/channel/link'));
    }

    public function test_the_json_feed_has_the_same_items_and_fields(): void
    {
        $response = $this->get('/feeds/products-tr.json');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=utf-8')
            ->assertHeader('X-Robots-Tag', 'noindex');

        $feed = $response->json();
        $xpath = $this->xpath($this->get('/feeds/products-tr.xml')->getContent());

        $this->assertSame('tr', $feed['language']);
        $this->assertSame('TRY', $feed['currency']);
        $this->assertSame($this->texts($xpath, '//item/g:id'), array_column($feed['items'], 'id'));

        $item = collect($feed['items'])->firstWhere('id', 'MUM-SIY-220');
        $this->assertSame('1250.00 TRY', $item['price']);
        $this->assertSame('1050.00 TRY', $item['sale_price']);
        $this->assertSame([['country' => 'TR', 'service' => 'Kargo', 'price' => '79.90 TRY']], $item['shipping']);
        $this->assertSame(588, $item['google_product_category']);

        $english = $this->get('/feeds/products-en.json')->json();
        $this->assertSame('Shipping', collect($english['items'])->firstWhere('id', 'MUM-SIY-220')['shipping'][0]['service']);
    }

    public function test_the_text_feed_has_a_row_per_item_with_the_same_values(): void
    {
        $response = $this->get('/feeds/products-tr.csv');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=utf-8')
            ->assertHeader('X-Robots-Tag', 'noindex');

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $response->getContent());
        rewind($handle);

        $rows = [];

        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }

        $header = array_shift($rows);
        $json = $this->get('/feeds/products-tr.json')->json('items');

        $this->assertSame(array_column($json, 'id'), array_column($rows, array_search('id', $header, true)));

        $row = array_combine($header, collect($rows)->first(fn (array $row): bool => $row[0] === 'MUM-SIY-220'));

        $this->assertSame('1250.00 TRY', $row['price']);
        $this->assertSame('1050.00 TRY', $row['sale_price']);
        $this->assertSame('TR::Kargo:79.90 TRY', $row['shipping']);
    }

    public function test_the_feed_follows_a_price_change(): void
    {
        $this->assertSame('1250.00 TRY', $this->item($this->xpath($this->get('/feeds/products-tr.xml')->getContent()), 'MUM-AMB-220')['price']);

        ProductVariant::query()->where('sku', 'MUM-AMB-220')->firstOrFail()->update(['price' => 129000]);

        $this->assertSame('1290.00 TRY', $this->item($this->xpath($this->get('/feeds/products-tr.xml')->getContent()), 'MUM-AMB-220')['price']);
    }

    private function xpath(string $xml): DOMXPath
    {
        $document = new DOMDocument;
        $this->assertTrue($document->loadXML($xml), 'well-formed XML');

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('g', self::G);

        return $xpath;
    }

    /** @return array<string, string> the item's single fields */
    private function item(DOMXPath $xpath, string $id): array
    {
        $fields = [];

        foreach ($xpath->query('//item[g:id="'.$id.'"]/g:*') ?: [] as $node) {
            if ($node->localName !== 'shipping' || ! isset($fields['shipping'])) {
                $fields[$node->localName] = $node->textContent;
            }
        }

        $this->assertNotSame([], $fields, "{$id} is in the feed");

        return $fields;
    }

    private function text(DOMXPath $xpath, string $query): string
    {
        return (string) $xpath->query($query)?->item(0)?->textContent;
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
