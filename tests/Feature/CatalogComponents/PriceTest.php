<?php

namespace Tests\Feature\CatalogComponents;

use Tests\TestCase;

class PriceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    public function test_a_regular_price_is_one_current_amount(): void
    {
        $html = (string) $this->blade('<x-price :amount="125000" />');

        $this->assertSame("<div class=\"price\"><span class=\"price__current\">1.250,00\u{a0}TL</span></div>", $html);
    }

    public function test_a_sale_reads_both_prices_and_the_discount(): void
    {
        $html = (string) $this->blade('<x-price :amount="105000" :compare="125000" size="lg" />');

        $this->assertSame(
            "<div class=\"price price--lg\"><span class=\"price__current price__current--sale\"><span class=\"visually-hidden\">İndirimli fiyat </span>1.050,00\u{a0}TL</span>"
            ."<s class=\"price__compare\"><span class=\"visually-hidden\">Önceki fiyat </span>1.250,00\u{a0}TL</s>"
            .'<span class="price__discount">%16 İndirim</span></div>',
            $html,
        );
    }

    public function test_the_card_price_has_no_discount_label(): void
    {
        $this->blade('<x-price :amount="105000" :compare="125000" :sale-label="false" />')
            ->assertSee('price__current--sale', false)
            ->assertDontSee('price__discount', false);
    }

    public function test_prefix_notes_and_the_variant_target(): void
    {
        $html = (string) $this->blade(
            '<x-price :amount="45000" prefix="En düşük" :notes="[\'KDV dâhil\']" :current="[\'data-variant-target\' => \'price\']" />'
        );

        $this->assertSame(
            "<div class=\"price\"><span class=\"price__from\">En düşük</span><span class=\"price__current\" data-variant-target=\"price\">450,00\u{a0}TL</span>"
            .'<span class="price__note">KDV dâhil</span></div>',
            $html,
        );
    }

    public function test_english_pages_write_the_currency_first(): void
    {
        app()->setLocale('en');

        $this->blade('<x-price :amount="105000" :compare="125000" />')
            ->assertSee("TRY\u{a0}1,050.00", false)
            ->assertSee('16%', false);
    }

    public function test_a_rating_without_reviews_says_so(): void
    {
        $this->assertSame('<span class="rating">Henüz değerlendirme yok</span>', (string) $this->blade('<x-rating :value="null" />'));
    }

    public function test_the_rating_rounds_its_stars_to_a_half(): void
    {
        $html = (string) $this->blade('<x-rating :value="4.8" :count="126" href="#reviews-title" large />');

        $this->assertSame(
            '<a class="rating rating--lg" href="#reviews-title"><span class="rating__stars" data-rating="5" aria-hidden="true"></span>'
            .'<span class="rating__value">4,8</span><span>126 değerlendirme</span></a>',
            $html,
        );

        $this->blade('<x-rating :value="4.3" />')->assertSee('data-rating="4.5"', false);
    }

    public function test_the_compact_rating_keeps_the_count_apart(): void
    {
        $html = (string) $this->blade('<x-rating :value="4.5" :count="1284" compact />');

        $this->assertSame(
            '<span class="rating rating--compact"><span class="rating__star" aria-hidden="true"></span>'
            .'<span class="rating__value" aria-hidden="true">4,5</span><span class="rating__count" aria-hidden="true">(1.284)</span>'
            .'<span class="visually-hidden">5 üzerinden 4,5, 1.284 değerlendirme</span></span>',
            $html,
        );
    }
}
