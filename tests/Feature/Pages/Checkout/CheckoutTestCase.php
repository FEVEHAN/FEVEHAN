<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Cart\CartService;
use App\Models\Product;
use App\Models\ProductVariant;
use Database\Seeders\SettingsSeeder;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Cart, checkout, payment and tracking on the design's sample day (17
 * December 2026, 10:00: before the cut-off), with the test payment
 * driver, without the Vite manifest, Turkish by default.
 */
abstract class CheckoutTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-17 10:00:00');
        $this->withoutVite();
        app()->setLocale('tr');
        config(['payments.driver' => 'fake']);

        $this->seed(SettingsSeeder::class);
        $this->seedAddressData();
    }

    protected function seedAddressData(): void
    {
        DB::table('cities')->insertOrIgnore([['id' => 34, 'name' => 'İstanbul']]);
        DB::table('districts')->insertOrIgnore([['id' => 1421, 'city_id' => 34, 'name' => 'Kadıköy']]);
        DB::table('places')->insertOrIgnore([['id' => 40512, 'district_id' => 1421, 'name' => 'Caferağa', 'postal_code' => '34710']]);
    }

    /** A published candle with one size: 1.250,00 TL. */
    protected function variant(?int $stock = 20, int $price = 125000): ProductVariant
    {
        $product = Product::factory()->create([
            'type' => 'candle',
            'status' => 'active',
            'availability' => 'available',
            'published_at' => now()->subMonth(),
        ]);

        return ProductVariant::factory()->for($product)->create([
            'size_code' => 'medium', 'price' => $price, 'compare_at_price' => null, 'stock' => $stock, 'is_default' => true, 'sort' => 0,
        ]);
    }

    protected function addToCart(ProductVariant $variant, int $quantity = 1): void
    {
        app(CartService::class)->add($variant->getKey(), $quantity);
    }

    /**
     * A guest's checkout form, all fields right.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function guestForm(array $overrides = []): array
    {
        return array_replace_recursive([
            'email' => 'elif.demir@fevehan.com',
            'phone' => '532 000 00 00',
            'phone_country' => 'TR',
            'shipping' => [
                'first_name' => 'Elif',
                'last_name' => 'Demir',
                'city_id' => 34,
                'district_id' => 1421,
                'neighborhood_id' => 40512,
                'address_line' => 'Moda Cad. No.: 12 D.: 4',
            ],
            'billing_type' => 'individual',
            'billing_same_as_shipping' => '1',
            'shipping_method' => 'yurtici',
            'payment_method' => 'bank_transfer',
            'installments' => 1,
            'accept_terms' => '1',
        ], $overrides);
    }

    /**
     * The bank's answer as the hand-over page (payment-3ds) posts it.
     *
     * @return array<string, string>
     */
    protected function bankFields(string $html): array
    {
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $html, $matches, PREG_SET_ORDER);
        $fields = [];

        foreach ($matches as [, $name, $value]) {
            $fields[$name] = html_entity_decode($value);
        }

        unset($fields['_token']);

        return $fields;
    }

    /** A control of the page by its name (and value): the page's own form first, then the forms beside it. */
    protected function formField(TestResponse $page, string $name, ?string $value = null): Element
    {
        $selector = '[name="'.$name.'"]'.($value !== null ? '[value="'.$value.'"]' : '');
        $document = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
        $field = $document->querySelector('#checkout-form '.$selector) ?? $document->querySelector($selector);
        $this->assertNotNull($field, $name);

        return $field;
    }

    /** What the control shows: the text typed, the option chosen. */
    protected function formValue(TestResponse $page, string $name): ?string
    {
        $field = $this->formField($page, $name);

        return match (strtolower($field->tagName)) {
            'textarea' => $field->textContent,
            'select' => $field->querySelector('option[selected]')?->getAttribute('value'),
            default => $field->getAttribute('value'),
        };
    }

    protected function assertTicked(TestResponse $page, string $name, ?string $value = null): void
    {
        $this->assertTrue($this->formField($page, $name, $value)->hasAttribute('checked'), $name);
    }

    protected function assertNotTicked(TestResponse $page, string $name, ?string $value = null): void
    {
        $this->assertFalse($this->formField($page, $name, $value)->hasAttribute('checked'), $name);
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }
}
