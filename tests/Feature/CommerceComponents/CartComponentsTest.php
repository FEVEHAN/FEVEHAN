<?php

namespace Tests\Feature\CommerceComponents;

use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartTotals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * The cart components (ui.py › shipping_meter, totals, discount_box,
 * code_form, line_item; pages_shop.py › cart_page; pages_checkout.py ›
 * summary_aside, summary_toggle) rendered as a page would, checked against
 * the design system's markup: classes, data hooks for js/fields.js and
 * enhance.js, ARIA and the Turkish copy with config numbers.
 */
class CartComponentsTest extends TestCase
{
    private const NBSP = "\u{00A0}";

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
        $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00:00'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function render(string $template, array $data = []): string
    {
        return (string) $this->blade($template, $data);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function line(array $overrides = []): CartLine
    {
        return new CartLine(...array_merge([
            'id' => 5,
            'productId' => 1,
            'variantId' => 11,
            'name' => 'Amber ve Sedir',
            'url' => '/urun/amber-ve-sedir/',
            'variantLabel' => 'Orta · 220 g',
            'quantity' => 2,
            'unitPrice' => 125000,
            'compareAtPrice' => null,
            'stock' => null,
            'addedPrice' => 125000,
            'onSale' => false,
            'giftWrap' => false,
            'isGiftCard' => false,
            'isPersonalized' => false,
            'subscriptionInterval' => null,
            'shape' => 'jar',
            'tone' => 'amber',
            'image' => null,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function totals(array $overrides = []): CartTotals
    {
        return new CartTotals(...array_merge([
            'count' => 2,
            'subtotal' => 250000,
            'discount' => 37500,
            'discountRate' => 0.15,
            'code' => 'KIS15',
            'codeType' => 'percent',
            'codeLabel' => '%15 indirim',
            'pointsBalance' => 1240,
            'pointsUsable' => 1240,
            'pointsUsableValue' => 12400,
            'pointsUsed' => 0,
            'pointsValue' => 0,
            'shipping' => 0,
            'freeShipping' => true,
            'giftWrap' => 0,
            'hasGiftWrap' => false,
            'giftCard' => 0,
            'total' => 212500,
            'earnPoints' => 212,
            'threshold' => 150000,
            'shippingFee' => 7990,
        ], $overrides));
    }

    public function test_shipping_meter_says_what_is_left_to_free_shipping(): void
    {
        $html = $this->render('<x-shipping-meter :subtotal="100000" />');

        $this->assertStringContainsString('<div class="shipping-meter" data-shipping-meter>', $html);
        $this->assertStringContainsString('Ücretsiz kargo için <strong>500,00'.self::NBSP.'TL</strong> daha ekleyin.', $html);
        $this->assertStringContainsString('<progress class="progress__bar" max="1500" value="1000" aria-label="Ücretsiz kargo ilerlemesi">', $html);
        $this->assertStringContainsString('data-meter-text', $html);
    }

    public function test_shipping_meter_is_complete_at_the_threshold(): void
    {
        $html = $this->render('<x-shipping-meter :subtotal="150000" />');

        $this->assertStringContainsString('shipping-meter progress--complete', $html);
        $this->assertStringContainsString('<strong>Kargo ücretsiz.</strong>', $html);
    }

    public function test_totals_draw_the_cart_rows_with_their_live_hooks(): void
    {
        $html = $this->render('<x-totals :rows="$rows" :note="$note" />', [
            'rows' => $this->totals()->rows('cart', live: true),
            'note' => 'KDV dâhil.',
        ]);

        $this->assertStringContainsString('data-cart-row="subtotal"', $html);
        $this->assertStringContainsString('data-cart-row="discount"', $html);
        $this->assertStringContainsString('<span class="discount-tag">', $html);
        $this->assertStringContainsString('KIS15', $html);
        $this->assertMatchesRegularExpression('/data-cart-row="points"[^>]*hidden/', $html);
        $this->assertStringContainsString('data-cart-row="shipping"', $html);
        $this->assertStringContainsString('Ücretsiz', $html);
        $this->assertStringContainsString('data-cart-total', $html);
        $this->assertStringContainsString('2.125,00'.self::NBSP.'TL', $html);
        $this->assertStringContainsString('<p class="totals__note">KDV dâhil.</p>', $html);
    }

    public function test_checkout_rows_wait_hidden_for_the_payment_choice(): void
    {
        $html = $this->render('<x-totals :rows="$rows" />', ['rows' => $this->totals()->rows('checkout', live: true)]);

        $this->assertMatchesRegularExpression('/data-checkout-row="transfer"[^>]*hidden/', $html);
        $this->assertStringContainsString('Havale İndirimi (%3)', $html);
        $this->assertMatchesRegularExpression('/data-checkout-row="interest"[^>]*hidden/', $html);
        $this->assertMatchesRegularExpression('/data-checkout-row="cod"[^>]*hidden/', $html);
        $this->assertStringContainsString('data-checkout-shipping', $html);
        $this->assertStringContainsString('data-checkout-total', $html);
    }

    public function test_discount_form_is_closed_and_lists_every_applied_code(): void
    {
        $html = $this->render('<x-discount-form prefix="cart" action="/sepet/indirim/" :applied="$applied" />', [
            'applied' => [['code' => 'KIS15', 'label' => '%15 indirim'], ['code' => 'HK7Q-2M9X-4PLD', 'label' => 'Hediye kartı · 500,00 TL']],
        ]);

        $this->assertStringContainsString('<details class="discount">', $html);
        $this->assertStringNotContainsString('<details class="discount" open', $html);
        $this->assertStringContainsString('İndirim Kodu veya Hediye Kartı', $html);
        $this->assertStringContainsString('<form class="discount__form" id="cart-discount" action="/sepet/indirim/" method="post"', $html);
        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringContainsString('id="cart-code"', $html);
        $this->assertStringContainsString('name="coupon_code"', $html);
        $this->assertSame(2, substr_count($html, 'name="remove_coupon"'));
        $this->assertStringContainsString('value="HK7Q-2M9X-4PLD"', $html);
        $this->assertStringContainsString('aria-label="KIS15 kodunu kaldır"', $html);
        $this->assertStringContainsString('form="cart-discount"', $html);
    }

    public function test_discount_form_opens_with_the_members_coupons_and_applies_one_in_one_press(): void
    {
        $html = $this->render('<x-discount-form prefix="cart" action="/sepet/indirim/" :offers="[[\'code\' => \'KARGO0\', \'label\' => \'Ücretsiz Kargo\']]" keeps="cart-form" />');

        $this->assertStringContainsString('<details class="discount" open>', $html);
        $this->assertStringContainsString('data-keeps="cart-form"', $html);
        $this->assertStringContainsString('Sepetinize Uyan Kuponlar', $html);
        $this->assertStringContainsString('KARGO0 · Ücretsiz Kargo</button>', $html);
        $this->assertMatchesRegularExpression('/<button class="chip" type="submit"(?=[^>]* form="cart-discount")(?=[^>]* name="coupon_code")(?=[^>]* value="KARGO0")[^>]* formnovalidate/', $html);
    }

    public function test_discount_form_accepts_a_single_code(): void
    {
        $html = $this->render('<x-discount-form prefix="as" action="/x" :applied="[\'code\' => \'KIS15\', \'label\' => \'%15 indirim\']" />');

        $this->assertSame(1, substr_count($html, 'name="remove_coupon"'));
        $this->assertStringContainsString('KIS15 · %15 indirim', $html);
    }

    public function test_points_use_offers_the_balance_with_its_rule(): void
    {
        $html = $this->render('<x-points-use :points="1240" :value="12400" tier="Gümüş" form="cart-form" />');

        $this->assertStringContainsString('Gümüş Üye', $html);
        $this->assertStringContainsString('1.240 puan', $html);
        $this->assertStringContainsString('name="use_points"', $html);
        $this->assertStringContainsString('data-points-value="124.00"', $html);
        $this->assertStringContainsString('form="cart-form"', $html);
        $this->assertStringContainsString('aria-describedby="use-points-tip"', $html);
        $this->assertStringContainsString('En az 100 puan', $html);
        $this->assertStringNotContainsString(' checked', $html);
    }

    public function test_sample_picker_counts_the_choice_and_shuts_sold_out_boxes(): void
    {
        $html = $this->render('<x-sample-picker :samples="$samples" :selected="[\'lavanta\']" />', [
            'samples' => [
                ['value' => 'lavanta', 'name' => 'Lavanta', 'meta' => 'Çiçeksi', 'shape' => 'jar', 'tone' => 'lilac'],
                ['value' => 'incir', 'name' => 'İncir', 'meta' => 'Meyveli', 'shape' => 'jar', 'tone' => 'green'],
                ['value' => 'kehribar', 'name' => 'Kehribar', 'sold_out' => true, 'shape' => 'jar', 'tone' => 'amber'],
            ],
        ]);

        $this->assertStringContainsString('data-max="2"', $html);
        $this->assertStringContainsString('Ücretsiz 2 Deneme Boyu Seçin', $html);
        $this->assertStringContainsString('1 / 2 seçildi.', $html);
        $this->assertSame(3, substr_count($html, 'name="samples[]"'));
        $this->assertMatchesRegularExpression('/value="lavanta" form="cart-form"\s+checked/', $html);
        $this->assertMatchesRegularExpression('/value="kehribar" form="cart-form"\s+disabled/', $html);
        $this->assertStringContainsString('Tükendi', $html);
    }

    public function test_sample_picker_says_how_to_change_when_full(): void
    {
        $html = $this->render('<x-sample-picker :samples="$samples" :selected="[\'a\', \'b\']" />', [
            'samples' => [['value' => 'a', 'name' => 'A'], ['value' => 'b', 'name' => 'B']],
        ]);

        $this->assertStringContainsString('2 / 2 seçildi. Değiştirmek için birini kaldırın.', $html);
    }

    public function test_gift_note_has_a_counted_note_and_message_ideas(): void
    {
        $html = $this->render('<x-gift-note value="Mutlu yıllar" :season="false" />');

        $this->assertStringContainsString('name="gift_message"', $html);
        $this->assertStringContainsString('maxlength="200"', $html);
        $this->assertStringContainsString('Not Kartı', $html);
        $this->assertStringContainsString('Mutlu yıllar', $html);
        $this->assertStringContainsString('Tüm Mesajlar', $html);
        $this->assertStringContainsString('id="gift-message-ideas"', $html);
        $this->assertStringContainsString('data-gift-ideas="gift-message"', $html);
        $this->assertStringContainsString('data-lazy="open"', $html);
        $this->assertStringContainsString('data-fill-text', $html);
        $this->assertStringNotContainsString('Bu Dönem', $html);
    }

    public function test_gift_note_puts_the_season_first_and_marks_it_while_it_lasts(): void
    {
        $valentines = $this->render('<x-gift-note :season="$season" />', ['season' => ['key' => 'sevgililer-gunu', 'over' => false]]);
        $over = $this->render('<x-gift-note :season="$season" />', ['season' => ['key' => 'sevgililer-gunu', 'over' => true]]);
        $unknown = $this->render('<x-gift-note :season="$season" />', ['season' => ['key' => 'bahar', 'over' => false]]);

        $this->assertMatchesRegularExpression('/gift-message-ideas-label">[^<]*<\/span><div class="gift-note__chips"><button class="chip"[^>]*data-fill-from="gift-message-ideas-sevgililer-gunu-1">Sevgililer Günü</', $valentines);
        $this->assertStringContainsString('id="gift-message-ideas-sevgililer-gunu-title" tabindex="-1">Sevgililer Günü</h3><span class="badge badge--accent">Bu Dönem</span>', $valentines);
        $this->assertSame(1, substr_count($valentines, 'Bu Dönem'));
        $this->assertSame(4, substr_count($valentines, 'class="chip" type="button" data-fill='));

        foreach ([$over, $unknown] as $html) {
            $this->assertStringNotContainsString('Bu Dönem', $html);
            $this->assertMatchesRegularExpression('/gift-message-ideas-label">[^<]*<\/span><div class="gift-note__chips"><button class="chip"[^>]*data-fill-from="gift-message-ideas-yilbasi-1">Yılbaşı</', $html);
        }
    }

    public function test_line_item_works_inside_the_cart_form(): void
    {
        $html = $this->render('<x-line-item :line="$line" :discount-rate="0.15" />', ['line' => $this->line()]);

        $this->assertStringContainsString('<li class="line-item" data-cart-line data-unit-price="1250.00" data-discount-rate="0.15">', $html);
        $this->assertStringContainsString('<a href="/urun/amber-ve-sedir/">Amber ve Sedir</a>', $html);
        $this->assertStringContainsString('Orta · 220 g', $html);
        $this->assertStringContainsString('data-line-total>2.500,00'.self::NBSP.'TL', $html);
        $this->assertStringContainsString('name="items[5][quantity]"', $html);
        $this->assertStringContainsString('aria-label="Amber ve Sedir adedi"', $html);
        $this->assertStringContainsString('name="move_to_wishlist"', $html);
        $this->assertStringContainsString('name="remove"', $html);
        $this->assertStringContainsString('value="5"', $html);
        $this->assertStringContainsString('<span class="visually-hidden">: Amber ve Sedir</span>', $html);
        $this->assertStringNotContainsString('wire:', $html);
    }

    public function test_line_item_warns_at_the_stock_limit_and_after_a_price_drop(): void
    {
        $html = $this->render('<x-line-item :line="$line" />', ['line' => $this->line([
            'quantity' => 3,
            'stock' => 3,
            'addedPrice' => 140000,
        ])]);

        $this->assertStringContainsString('max="3"', $html);
        $this->assertStringContainsString('alert--warning', $html);
        $this->assertStringContainsString('Stokta son 3 adet kaldı; daha fazla eklenemiyor.', $html);
        $this->assertStringContainsString('alert--success', $html);
        $this->assertStringContainsString('Fiyatı siz sepetteyken 1.400,00'.self::NBSP.'TL’den 1.250,00'.self::NBSP.'TL’ye düştü; yeni fiyat geçerli.', $html);
    }

    public function test_compact_line_item_shows_the_quantity_badge_without_controls(): void
    {
        $html = $this->render('<x-line-item :line="$line" compact />', ['line' => $this->line(['giftWrap' => true])]);

        $this->assertStringContainsString('<span class="badge badge--count line-item__qty-badge" aria-hidden="true">2</span>', $html);
        $this->assertStringContainsString('<p class="line-item__title">Amber ve Sedir</p>', $html);
        $this->assertStringContainsString('2 adet', $html);
        $this->assertStringContainsString('Hediye paketi', $html);
        $this->assertStringNotContainsString('data-cart-line', $html);
        $this->assertStringNotContainsString('name="remove"', $html);
    }

    public function test_line_item_in_the_drawer_calls_the_drawer_actions(): void
    {
        $html = $this->render('<x-line-item :line="$line" livewire="drawer" />', ['line' => $this->line()]);

        $this->assertStringContainsString('wire:change="setQuantity(5, $event.target.value)"', $html);
        $this->assertStringContainsString('wire:click.prevent="remove(5)"', $html);
    }

    public function test_cart_summary_sends_the_cart_form_to_checkout(): void
    {
        $html = $this->render('<x-order-summary context="cart" :lines="$lines" :totals="$totals" :member="true" tier="Gümüş" action="/sepet/indirim/" />', [
            'lines' => new Collection([$this->line()]),
            'totals' => $this->totals(),
        ]);

        $this->assertStringContainsString('aria-labelledby="summary-title"', $html);
        $this->assertStringContainsString('id="cart-discount"', $html);
        $this->assertStringContainsString('name="use_points"', $html);
        $this->assertStringContainsString('data-cart-total', $html);
        $this->assertStringContainsString('KDV dâhil. Teslimat adresine göre kargo süresi ödeme adımında kesinleşir.', $html);
        $this->assertStringContainsString('<div id="cart-checkout">', $html);
        $this->assertStringContainsString('form="cart-form"', $html);
        $this->assertStringContainsString('formaction="'.route('checkout').'"', $html);
        $this->assertStringContainsString('ya da hızlı öde', $html);
        $this->assertStringContainsString('14 gün içinde ücretsiz iade', $html);
    }

    public function test_checkout_summary_lists_the_lines_and_what_the_order_earns(): void
    {
        $html = $this->render('<x-order-summary :lines="$lines" :totals="$totals" :member="false" action="/sepet/indirim/" />', [
            'lines' => new Collection([$this->line()]),
            'totals' => $this->totals(),
        ]);

        $this->assertStringContainsString('aria-labelledby="co-summary"', $html);
        $this->assertStringContainsString('line-items line-items--compact', $html);
        $this->assertStringContainsString('id="as-discount"', $html);
        $this->assertStringContainsString('data-checkout-total', $html);
        $this->assertStringContainsString('Bu siparişten 212 puan, üstüne', $html);
        $this->assertStringContainsString('14:00’e kadar verilen sipariş aynı gün kargoda', $html);
    }

    public function test_summary_toggle_keeps_the_total_in_view(): void
    {
        $html = $this->render('<x-order-summary toggle :lines="$lines" :totals="$totals" :member="true" tier="Altın" action="/x" />', [
            'lines' => new Collection([$this->line()]),
            'totals' => $this->totals(),
        ]);

        $this->assertStringContainsString('<details class="summary-toggle">', $html);
        $this->assertStringContainsString('Sipariş Özeti (2 Ürün)', $html);
        $this->assertStringContainsString('<span class="summary-toggle__total" data-checkout-total>2.125,00'.self::NBSP.'TL</span>', $html);
        $this->assertStringContainsString('id="st-discount"', $html);
        $this->assertStringContainsString('Bu siparişten 212 puan kazanacaksınız.', $html);
    }
}
