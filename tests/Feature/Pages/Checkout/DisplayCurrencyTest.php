<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Settings\ShopSettings;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Support\Currency;
use App\Support\Format;
use Illuminate\Support\Facades\Http;

/**
 * The display currency (decision 0065): a visitor who chose USD or EUR
 * sees the approximate amount beside the lira price in the catalogue and
 * the cart, in the page's number format; checkout, structured data and
 * the amount charged stay in Turkish lira. A currency is offered only
 * while it is on and has a rate (manual, else the central bank's daily
 * one, fetched by currency:rates).
 */
class DisplayCurrencyTest extends CheckoutTestCase
{
    private const TABLE = '<?xml version="1.0" encoding="UTF-8"?><Tarih_Date Tarih="24.12.2026" Date="12/24/2026" Bulten_No="2026/243">'
        .'<Currency CrossOrder="0" Kod="USD" CurrencyCode="USD"><Unit>1</Unit><ForexBuying>51.4146</ForexBuying><ForexSelling>51.5072</ForexSelling></Currency>'
        .'<Currency CrossOrder="9" Kod="EUR" CurrencyCode="EUR"><Unit>1</Unit><ForexBuying>54.9335</ForexBuying><ForexSelling>55.0325</ForexSelling></Currency>'
        .'<Currency CrossOrder="11" Kod="JPY" CurrencyCode="JPY"><Unit>100</Unit><ForexBuying>32.1</ForexBuying><ForexSelling>32.5</ForexSelling></Currency>'
        .'</Tarih_Date>';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * The central bank's rates as currency:rates stores them, fetched now.
     *
     * @param  array<string, float>  $rates
     */
    private function fetched(array $rates = ['USD' => 51.5072, 'EUR' => 55.0325], ?string $at = null): void
    {
        Setting::put(ShopSettings::EXCHANGE_RATES, array_map(
            fn (float $rate): array => ['rate' => $rate, 'date' => '2026-12-17', 'fetched_at' => $at ?? now()->toIso8601String()],
            $rates,
        ));
        ShopSettings::forget();
        ShopSettings::apply();
    }

    /** @param  array<string, array<string, mixed>>  $currencies */
    private function regional(array $currencies): void
    {
        Setting::put(ShopSettings::REGIONAL, ['currencies' => $currencies, 'phone_countries' => ['TR' => '+90'], 'phone_countries_more' => []]);
        ShopSettings::forget();
        ShopSettings::apply();
    }

    public function test_the_estimate_is_written_the_way_each_language_writes_money(): void
    {
        $this->assertSame("≈\u{00A0}24,27\u{00A0}USD", Format::approx(24.268, 'USD', 'tr'));
        $this->assertSame("≈\u{00A0}USD\u{00A0}24.27", Format::approx(24.268, 'USD', 'en'));
        $this->assertSame("≈\u{00A0}1.234,50\u{00A0}EUR", Format::approx(1234.5, 'EUR', 'tr'));
        $this->assertSame("≈\u{00A0}EUR\u{00A0}1,234.50", Format::approx(1234.5, 'EUR', 'en'));
    }

    public function test_a_product_page_shows_the_estimate_beside_the_lira_price_and_keeps_its_data_in_lira(): void
    {
        $this->fetched();
        $variant = $this->variant();

        $response = $this->withSession(['currency' => 'USD'])->get($variant->product->url)->assertOk();

        $response
            ->assertSee("1.250,00\u{00A0}TL")
            ->assertSee("<span class=\"price__note\" data-variant-target=\"approx\">≈\u{00A0}24,27\u{00A0}USD</span>", false)
            ->assertSee('data-currency="USD" data-currency-rate="51.5072"', false)
            ->assertSee('· USD</span>', false);

        $this->assertMatchesRegularExpression('/"priceCurrency":\s*"TRY"/', (string) $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/"priceCurrency":\s*"USD"/', (string) $response->getContent());
        $this->assertSame('private', $response->headers->getCacheControlDirective('private') ? 'private' : 'public', 'a page drawn in a visitor’s currency is never kept by a shared cache');

        $lira = $this->withSession(['currency' => 'TRY'])->get($variant->product->url)->assertOk();
        $lira->assertDontSee('≈')->assertDontSee('data-currency=', false);
        $this->assertTrue((bool) $lira->headers->getCacheControlDirective('public'));
    }

    public function test_each_size_carries_its_estimate_for_the_size_picker(): void
    {
        $this->fetched();
        $variant = $this->variant();
        ProductVariant::factory()->for($variant->product)->create([
            'size_code' => 'large', 'price' => 200000, 'compare_at_price' => null, 'stock' => 5, 'is_default' => false, 'sort' => 1,
        ]);

        $this->withSession(['currency' => 'USD'])->get($variant->product->url)->assertOk()
            ->assertSee("data-variant-approx=\"≈\u{00A0}24,27\u{00A0}USD\"", false)
            ->assertSee("data-variant-approx=\"≈\u{00A0}38,83\u{00A0}USD\"", false);

        $this->withSession(['currency' => 'TRY'])->get($variant->product->url)->assertOk()
            ->assertDontSee('data-variant-approx', false);
    }

    public function test_the_cart_shows_estimates_and_says_payment_is_in_lira_in_both_languages(): void
    {
        $this->fetched();
        $this->addToCart($this->variant(), 2);

        $this->withSession(['currency' => 'EUR'])->get(route('cart'))->assertOk()
            ->assertSee("2.500,00\u{00A0}TL")
            ->assertSee("<span class=\"line-item__price-unit\" data-line-approx>≈\u{00A0}45,43\u{00A0}EUR</span>", false)
            ->assertSee("<span data-cart-approx>≈\u{00A0}45,43\u{00A0}EUR</span>", false)
            ->assertSee('Ödeme her zaman Türk lirası ile alınır.');

        $this->withSession(['currency' => 'EUR'])->get(route('en.cart'))->assertOk()
            ->assertSee("TRY\u{00A0}2,500.00")
            ->assertSee("<span class=\"line-item__price-unit\" data-line-approx>≈\u{00A0}EUR\u{00A0}45.43</span>", false)
            ->assertSee("<span data-cart-approx>≈\u{00A0}EUR\u{00A0}45.43</span>", false)
            ->assertSee('Payment is always taken in Turkish lira.');
    }

    public function test_checkout_shows_no_estimate_only_that_payment_is_in_lira(): void
    {
        $this->fetched();
        $this->addToCart($this->variant(), 2);

        $this->withSession(['currency' => 'USD'])->get(route('checkout'))->assertOk()
            ->assertSee("2.500,00\u{00A0}TL")
            ->assertDontSee('≈')
            ->assertDontSee('data-currency=', false)
            ->assertSee('Ödeme her zaman Türk lirası ile alınır.');

        app()->setLocale('tr');
        $this->withSession(['currency' => 'TRY'])->get(route('checkout'))->assertOk()
            ->assertDontSee('Ödeme her zaman Türk lirası ile alınır.');
    }

    public function test_a_currency_without_a_rate_is_not_offered_and_cannot_be_chosen(): void
    {
        $this->assertSame(['TRY'], array_keys(config('shop.currencies')), 'no rate is known yet');

        $this->from(route('about'))->post(route('locale.currency'), ['currency' => 'USD'])
            ->assertSessionHasErrors('currency')
            ->assertSessionMissing('currency');

        $this->addToCart($this->variant());
        $this->withSession(['currency' => 'USD'])->get(route('cart'))->assertOk()
            ->assertDontSee('≈')
            ->assertDontSee('value="USD"', false)
            ->assertSee('· TL</span>', false);
    }

    public function test_a_rate_that_was_not_refreshed_for_too_long_withdraws_the_currency(): void
    {
        $this->fetched(at: now()->subDays(8)->toIso8601String());
        $this->assertSame(['TRY'], array_keys(config('shop.currencies')));

        $this->fetched(at: now()->subDays(6)->toIso8601String());
        $this->assertSame(['TRY', 'USD', 'EUR'], array_keys(config('shop.currencies')));
    }

    public function test_the_manual_rate_goes_before_the_fetched_one_and_works_without_it(): void
    {
        $this->regional([
            'TRY' => ['label' => 'TL · ₺', 'name' => 'Türk lirası', 'active' => true],
            'USD' => ['label' => 'USD · $', 'name' => 'ABD doları', 'active' => true, 'rate' => 50],
            'EUR' => ['label' => 'EUR · €', 'name' => 'Euro', 'active' => true],
        ]);

        $this->assertSame(['TRY', 'USD'], array_keys(config('shop.currencies')));
        $this->assertSame(50.0, Currency::rate('USD'));
        $this->assertNull(Currency::rate('EUR'));

        $this->fetched();

        $this->assertSame(50.0, Currency::rate('USD'));
        $this->assertSame(55.0325, Currency::rate('EUR'));
        $this->assertSame(25.0, Currency::convert(125000, 'USD'));
    }

    public function test_a_currency_switched_off_while_in_a_session_falls_back_to_lira(): void
    {
        $this->fetched();
        $this->regional([
            'TRY' => ['label' => 'TL · ₺', 'name' => 'Türk lirası', 'active' => true],
            'USD' => ['label' => 'USD · $', 'name' => 'ABD doları', 'active' => false],
            'EUR' => ['label' => 'EUR · €', 'name' => 'Euro', 'active' => true],
        ]);
        $this->addToCart($this->variant());

        foreach (['cart' => '· TL</span>', 'en.cart' => '· TRY</span>'] as $route => $label) {
            $this->withSession(['currency' => 'USD'])->get(route($route))->assertOk()
                ->assertDontSee('≈')
                ->assertDontSee('value="USD"', false)
                ->assertSee('value="EUR"', false)
                ->assertSee($label, false);
        }
    }

    public function test_the_choice_is_kept_in_a_cookie_and_going_back_to_lira_removes_it(): void
    {
        $this->fetched();
        $this->addToCart($this->variant());

        $back = route('about');

        foreach (['locale.currency', 'en.locale.currency'] as $route) {
            $this->from($back)->post(route($route), ['currency' => 'USD'])
                ->assertStatus(303)
                ->assertRedirect($back)
                ->assertSessionHas('currency', 'USD')
                ->assertCookie(Currency::COOKIE, 'USD');

            $this->from(route('about'))->post(route($route), ['currency' => 'TRY'])
                ->assertStatus(303)
                ->assertSessionHas('currency', 'TRY')
                ->assertCookieExpired(Currency::COOKIE);

            $this->from(route('about'))->post(route($route), ['currency' => 'XYZ'])
                ->assertSessionHasErrors('currency')
                ->assertSessionHas('currency', 'TRY');
        }

        $this->flushSession();
        app()->setLocale('tr');
        $this->withCookie(Currency::COOKIE, 'EUR')->get(route('cart'))->assertOk()
            ->assertSee("≈\u{00A0}22,71\u{00A0}EUR")
            ->assertSee('· EUR</span>', false);
    }

    public function test_the_command_stores_the_selling_rates_of_the_table(): void
    {
        Http::fake(['www.tcmb.gov.tr/*' => Http::response(self::TABLE, 200, ['Content-Type' => 'text/xml'])]);

        $this->artisan('currency:rates')->assertSuccessful();

        $stored = Setting::get(ShopSettings::EXCHANGE_RATES);
        $this->assertSame(['USD', 'EUR'], array_keys($stored), 'only the currencies the shop knows');
        $this->assertSame(51.5072, $stored['USD']['rate']);
        $this->assertSame(55.0325, $stored['EUR']['rate']);
        $this->assertSame('2026-12-24', $stored['USD']['date']);
        $this->assertSame(['TRY', 'USD', 'EUR'], array_keys(config('shop.currencies')));
        $this->assertSame(24.27, Currency::convert(125000, 'USD'));
        Http::assertSentCount(1);
    }

    public function test_a_failed_fetch_keeps_the_stored_rates(): void
    {
        $this->fetched(['USD' => 50.0]);
        Http::fake(['www.tcmb.gov.tr/*' => Http::response('Service Unavailable', 503)]);

        $this->artisan('currency:rates')->assertFailed();
        $this->assertEquals(50.0, Setting::get(ShopSettings::EXCHANGE_RATES)['USD']['rate']);

        Http::fake(['www.tcmb.gov.tr/*' => Http::response('<html>bakım</html>')]);

        $this->artisan('currency:rates')->assertFailed();
        $this->assertSame(50.0, Currency::rate('USD'));
    }

    public function test_a_rate_quoted_per_hundred_units_is_stored_per_unit(): void
    {
        $this->regional([
            'TRY' => ['label' => 'TL · ₺', 'name' => 'Türk lirası', 'active' => true],
            'JPY' => ['label' => 'JPY · ¥', 'name' => 'Japon yeni', 'active' => true],
        ]);
        Http::fake(['www.tcmb.gov.tr/*' => Http::response(self::TABLE)]);

        $this->artisan('currency:rates')->assertSuccessful();

        $this->assertSame(0.325, Currency::rate('JPY'));
    }
}
