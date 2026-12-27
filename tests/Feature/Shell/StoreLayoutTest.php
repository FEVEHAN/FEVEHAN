<?php

namespace Tests\Feature\Shell;

use App\Models\Setting;
use App\Providers\ViewServiceProvider;
use App\View\Storefront;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The layouts (design-system/src/shell.py › store_page, focused_page,
 * system_page; component API › App Shell): the shell's parts in order,
 * the navigation's current page, the head by route kind, and the currency
 * choice.
 */
class StoreLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->register(ViewServiceProvider::class);
        $this->withoutVite();
        app()->setLocale('tr');
    }

    public function test_store_layout_renders_the_whole_shell_in_order(): void
    {
        $this->blade('<x-layouts.store title="Mum" drawer><p>İçerik</p></x-layouts.store>')
            ->assertSeeInOrder([
                '<!DOCTYPE html>',
                '<html lang="tr" dir="ltr">',
                '<title>Mum · '.config('shop.brand').'</title>',
                '<a class="skip-link" href="#content">İçeriğe Geç</a>',
                '<div class="app-shell">',
                '<aside class="announcement-bar" aria-label="Duyuru">',
                '<header class="top-bar">',
                '<nav class="side-rail" aria-label="Yan menü">',
                '<main class="app-main" id="content" tabindex="-1">',
                '<p>İçerik</p>',
                '<footer class="site-footer">',
                '<nav class="tab-bar" aria-label="Alt menü">',
                'class="support"',
                'cart.drawer',
                '<dialog class="drawer drawer--start site-menu" id="site-menu"',
                '<dialog class="sheet locale-dialog" id="locale"',
                '<dialog class="dialog" id="stock-alert"',
                '<dialog class="dialog search-palette" id="search-palette"',
                '<dialog class="dialog" id="cookie-settings"',
                '<div class="dock" data-dock>',
                '<div class="toast" id="update-toast"',
                '<div class="live-region" aria-live="polite" data-live></div>',
            ], false);
    }

    public function test_store_layout_leaves_out_what_the_page_turns_off(): void
    {
        $this->blade('<x-layouts.store title="Sepet" :announcement="false" :footer="false" :support="false"><p>İçerik</p></x-layouts.store>')
            ->assertDontSee('announcement-bar', false)
            ->assertDontSee('<footer class="site-footer">', false)
            ->assertDontSee('cart.drawer', false)
            ->assertDontSee('id="quick-view"', false)
            ->assertDontSee('class="support"', false);
    }

    public function test_quick_view_dialog_comes_with_a_quick_view_trigger(): void
    {
        $this->blade('<x-layouts.store title="Mum"><button type="button" data-quick-view="sedir">Hızlı Bak</button></x-layouts.store>')
            ->assertSee('<dialog class="dialog dialog--product quick-view-dialog" id="quick-view"', false);
    }

    public function test_navigation_marks_the_current_page_and_counts_the_cart(): void
    {
        $this->blade('<x-layouts.store title="Favorilerim" current="wishlist" :cart-count="3"><p>İçerik</p></x-layouts.store>')
            ->assertSee('<a class="side-rail__item" href="'.route('wishlist').'" aria-current="page">', false)
            ->assertSee('<a class="tab-bar__item" href="'.route('wishlist').'" aria-current="page">', false)
            ->assertSee('aria-label="Sepet, 3 ürün"', false)
            ->assertSee('<span class="visually-hidden">, 3 ürün</span>', false);
    }

    public function test_the_announcement_follows_the_season_setting(): void
    {
        Carbon::setTestNow('2026-12-18 10:00:00');
        Setting::put('season', ['name' => ['tr' => 'Sevgililer Günü', 'en' => 'Valentine’s Day'], 'last_order' => '2027-02-10']);

        $this->blade('<x-layouts.store title="Mum"><p>İçerik</p></x-layouts.store>')
            ->assertSee('<a href="'.route('gift-guide').'">Sevgililer Günü için son sipariş: 10 Şubat</a>', false);

        $season = app(Storefront::class)->season();
        $this->assertSame('Sevgililer Günü’ne', $season['goal']);
    }

    public function test_the_dated_lines_leave_after_the_last_order_day_and_the_name_and_colour_after_the_season(): void
    {
        Setting::put('season', ['name' => ['tr' => 'Yılbaşı', 'en' => 'New Year'], 'theme' => 'newyear', 'last_order' => '2026-12-22', 'day' => '2026-12-31']);
        $page = '<x-layouts.store title="Mum" drawer><p>İçerik</p></x-layouts.store>';
        $free = money((int) config('shop.free_shipping'), false).' üzeri ücretsiz kargo';

        Carbon::setTestNow('2026-12-22 23:30:00');

        $this->blade($page)
            ->assertSee('<html lang="tr" dir="ltr" data-season="newyear"', false)
            ->assertSee('<p>'.$free.' · <a href="'.route('gift-guide').'">Yılbaşı için son sipariş: 22 Aralık</a></p>', false)
            ->assertSee('<span class="site-menu__promo-eyebrow">Yılbaşı · Son sipariş 22 Aralık</span>', false)
            ->assertSee('<span class="collection-card__title">Yılbaşı Hediye Rehberi</span>', false);

        Carbon::setTestNow('2026-12-23 00:30:00');
        app()->forgetScopedInstances();

        $this->blade($page)
            ->assertSee('<html lang="tr" dir="ltr" data-season="newyear"', false)
            ->assertSee('<p>'.$free.'</p>', false)
            ->assertDontSee('son sipariş', false)
            ->assertDontSee('Son sipariş', false)
            ->assertDontSee('site-menu__promo', false)
            ->assertSee('<span class="collection-card__title">Yılbaşı Hediye Rehberi</span>', false);

        Carbon::setTestNow('2027-01-01 00:30:00');
        app()->forgetScopedInstances();

        $this->blade($page)
            ->assertSee('<html lang="tr" dir="ltr">', false)
            ->assertSee('<p>'.$free.'</p>', false)
            ->assertSee('<span class="collection-card__title">Hediye Rehberi</span>', false)
            ->assertDontSee('Yılbaşı');
    }

    public function test_a_season_without_a_day_of_its_own_ends_with_its_last_order_day(): void
    {
        Setting::put('season', ['name' => ['tr' => 'Sevgililer Günü', 'en' => 'Valentine’s Day'], 'theme' => 'love', 'last_order' => '2027-02-10']);

        Carbon::setTestNow('2027-02-10 18:00:00');
        $season = app(Storefront::class)->season();

        $this->assertTrue($season['open']);
        $this->assertFalse($season['over']);
        $this->assertSame('sevgililer-gunu', $season['key']);
        $this->assertSame('love', app(Storefront::class)->seasonTheme());

        Carbon::setTestNow('2027-02-11 09:00:00');
        app()->forgetScopedInstances();
        $season = app(Storefront::class)->season();

        $this->assertFalse($season['open']);
        $this->assertTrue($season['over']);
        $this->assertNull(app(Storefront::class)->seasonLine());
        $this->assertNull(app(Storefront::class)->seasonTheme());
        $this->assertSame('Hediye Rehberi', app(Storefront::class)->giftGuideTitle());
    }

    public function test_the_season_goal_is_the_dative_in_turkish_and_the_name_in_english(): void
    {
        $this->assertSame('Yılbaşına', app(Storefront::class)->season()['goal']);

        app()->setLocale('en');
        app()->forgetScopedInstances();

        $this->assertSame(__('Yılbaşı'), app(Storefront::class)->season()['goal']);
    }

    public function test_an_announcement_set_to_false_hides_the_bar(): void
    {
        Setting::put('announcement', false);

        $this->blade('<x-layouts.store title="Mum"><p>İçerik</p></x-layouts.store>')
            ->assertDontSee('announcement-bar', false);
    }

    public function test_a_public_page_gets_canonical_hreflang_and_open_graph(): void
    {
        $this->onRoute('about');

        $own = shop_url('hakkimizda/');

        $this->blade('<x-layouts.store title="Hakkımızda" description="Atölyemiz ve kokularımız."><p>İçerik</p></x-layouts.store>')
            ->assertSee('<link rel="canonical" href="'.$own.'">', false)
            ->assertSee('<link rel="alternate" type="text/markdown" href="'.$own.'index.md">', false)
            ->assertSee('<link rel="alternate" hreflang="tr" href="'.$own.'">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="'.shop_url('en/about/').'">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.$own.'">', false)
            ->assertSee('<meta property="og:title" content="Hakkımızda · '.config('shop.brand').'">', false)
            ->assertSee('<meta property="og:locale:alternate" content="en_GB">', false)
            ->assertSee('<script type="speculationrules">', false)
            ->assertDontSee('name="robots"', false);
    }

    public function test_another_state_of_a_public_address_passes_its_own_robots(): void
    {
        $this->onRoute('about');

        $this->blade('<x-layouts.store title="Mum" robots="noindex, follow"><p>İçerik</p></x-layouts.store>')
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertDontSee('rel="canonical"', false);
    }

    public function test_a_page_without_a_public_route_is_never_indexed(): void
    {
        $this->blade('<x-layouts.store title="Hesabım"><p>İçerik</p></x-layouts.store>')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('rel="canonical"', false)
            ->assertDontSee('og:title', false);
    }

    public function test_the_english_page_uses_its_own_manifest(): void
    {
        app()->setLocale('en');

        $this->blade('<x-layouts.store title="Candles"><p>Content</p></x-layouts.store>')
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('<link rel="manifest" href="/manifest.en.webmanifest">', false);
    }

    public function test_checkout_layout_is_focused(): void
    {
        $this->blade('<x-layouts.checkout title="Ödeme" :cart-count="2"><p>Adım</p></x-layouts.checkout>')
            ->assertSee('<div class="app-shell app-shell--focused">', false)
            ->assertSee('<header class="checkout-header">', false)
            ->assertSee('Güvenli Ödeme')
            ->assertSee('aria-label="Sepete dön, 2 ürün"', false)
            ->assertSee('<footer class="checkout-footer">', false)
            ->assertSee(route('pre-information'), false)
            ->assertDontSee('<header class="top-bar">', false)
            ->assertDontSee('<nav class="tab-bar"', false);
    }

    public function test_system_layout_has_the_brand_only(): void
    {
        $this->blade('<x-layouts.system title="Bakım"><p>İçerik</p></x-layouts.system>')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('<div class="checkout-header__inner"><a class="brand" href="'.route('home').'">', false)
            ->assertDontSee('<header class="top-bar">', false)
            ->assertDontSee('<footer', false);
    }

    public function test_auth_layout_puts_the_aside_beside_the_form(): void
    {
        $this->blade('<x-layouts.auth title="Giriş Yap" description="Hesabınıza girin."><form>Form</form><x-slot:aside><p>Neden üye olmalı?</p></x-slot:aside></x-layouts.auth>')
            ->assertSeeInOrder([
                '<h1 class="title-lg">Giriş Yap</h1>',
                '<div class="auth-layout">',
                '<div class="auth-layout__main"><form>Form</form>',
                '<aside class="auth-layout__aside" aria-label="Giriş Yap: ayrıntılar">',
            ], false);
    }

    public function test_document_layout_has_a_table_of_contents_for_every_screen(): void
    {
        $this->blade('<x-layouts.store title="Gizlilik"><x-layouts.document :sections="$sections"><h2 id="veri">Veri</h2></x-layouts.document></x-layouts.store>', [
            'sections' => [['Veri', 'veri'], ['Haklar', 'haklar']],
        ])
            ->assertSee('<details class="accordion__item toc-mobile">', false)
            ->assertSee('<nav class="toc" aria-labelledby="toc-t" data-toc>', false)
            ->assertSee('<a href="#haklar">Haklar</a>', false);
    }

    public function test_contact_layout_lists_every_channel_and_the_form(): void
    {
        $this->blade('<x-layouts.store title="İletişim"><x-layouts.contact :open="true" /></x-layouts.store>')
            ->assertSee('<span class="status status--success">Şu an açığız</span>', false)
            ->assertSee('action="'.route('contact.store').'"', false)
            ->assertSee('Doğrudan Ulaşın')
            ->assertSee('https://wa.me/', false)
            ->assertSee('Temsilciye Bağlan');
    }

    public function test_the_currency_choice_is_kept_and_the_visitor_goes_back(): void
    {
        $back = route('about');
        /* A currency is offered once it has a rate (ShopSettings::offeredCurrencies). */
        config(['shop.currencies.USD' => ['label' => 'USD · $', 'name' => 'ABD doları', 'active' => true, 'rate' => 51.5072]]);

        $this->from($back)
            ->post(route('locale.currency'), ['currency' => 'USD'])
            ->assertRedirect($back)
            ->assertStatus(303)
            ->assertSessionHas('currency', 'USD');

        $this->blade('<x-locale-button />')->assertSee('· USD</span>', false);
    }

    public function test_an_unknown_currency_is_refused(): void
    {
        $this->from(route('about'))
            ->post(route('locale.currency'), ['currency' => 'XYZ'])
            ->assertSessionHasErrors('currency')
            ->assertSessionMissing('currency');
    }

    /** Renders as if the request were on a real named route (its kind decides the head). */
    private function onRoute(string $name): void
    {
        $route = app('router')->getRoutes()->getByName($name);
        $request = Request::create(route($name));
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);
        app('url')->setRequest($request);
    }
}
