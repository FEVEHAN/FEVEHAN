<?php

namespace Tests\Feature\CatalogComponents;

use Illuminate\Support\Carbon;
use Illuminate\Support\Fluent;
use Tests\Feature\CatalogComponents\Concerns\BuildsCatalogFixtures;
use Tests\TestCase;

class GiftCardAndPromotionTest extends TestCase
{
    use BuildsCatalogFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
        Carbon::setTestNow('2026-12-18 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_gift_card_is_one_image_for_screen_readers(): void
    {
        $html = $this->squish((string) $this->blade('<x-gift-card-visual :amount="100000" code-end="4PLD" expires="12/27" to="Ayşe Yılmaz" />'));

        $this->assertStringStartsWith("<div class=\"gift-card-visual\" role=\"img\" aria-label=\"Hediye Kartı, 1.000,00\u{a0}TL, Ayşe Yılmaz için\"><span class=\"gift-card-visual__brand\" aria-hidden=\"true\">", $html);
        $this->assertStringContainsString("<span class=\"gift-card-visual__value\" aria-hidden=\"true\"><span class=\"gift-card-visual__to\">Ayşe Yılmaz için</span><span class=\"gift-card-visual__amount\">1.000,00\u{a0}TL</span></span>", $html);
        $this->assertStringContainsString('<span class="gift-card-visual__foot" aria-hidden="true"><span>•••• 4PLD</span><span>SKT 12/27</span></span></div>', $html);
    }

    public function test_the_live_preview_is_rewritten_by_the_form(): void
    {
        $html = (string) $this->blade('<x-gift-card-visual :amount="100000" expires="12/27" live small />');

        $this->assertStringContainsString("<div class=\"gift-card-visual gift-card-visual--sm\" role=\"img\" aria-label=\"Hediye Kartı, 1.000\u{a0}TL\" data-gc-card>", $html);
        $this->assertStringContainsString('<span class="gift-card-visual__to" data-gc-to data-empty>Alıcının Adı</span>', $html);
        $this->assertStringContainsString("<span class=\"gift-card-visual__amount\" data-gc-amount>1.000\u{a0}TL</span>", $html);
        $this->assertStringContainsString('<span>SKT <span data-gc-expires>12/27</span></span>', $html);
    }

    public function test_the_sender_is_written_in_the_ablative(): void
    {
        foreach (['Ayşe' => 'Ayşe’den', 'Ahmet' => 'Ahmet’ten', 'Can' => 'Can’dan', 'Burak' => 'Burak’tan', 'Ömür' => 'Ömür’den'] as $name => $from) {
            $this->blade('<x-gift-card-visual :amount="50000" :sender="$name" />', ['name' => $name])
                ->assertSee("<span>{$from}</span>", false)
                ->assertSee("Hediye Kartı, 500,00\u{a0}TL, {$name} gönderdi", false);
        }
    }

    public function test_the_recipient_page_shows_the_card_and_the_note(): void
    {
        $card = new Fluent(['code' => 'HK7Q-2M9X-4PLD', 'initial_amount' => 100000, 'balance' => 100000, 'expires_at' => '2027-12-18', 'sender_name' => 'Ayşe']);

        $html = $this->squish((string) $this->blade('<x-gift-card-view :card="$card" note="Mutlu yıllar!" />', ['card' => $card]));

        $this->assertStringStartsWith('<div class="gift-card-view"><div class="gift-card-visual"', $html);
        $this->assertStringContainsString('<span>•••• 4PLD</span><span>Ayşe’den</span>', $html);
        $this->assertStringContainsString('<blockquote class="gift-card-view__note"><p>Mutlu yıllar!</p><footer>Ayşe</footer></blockquote></div>', $html);
    }

    public function test_a_campaign_card_says_when_it_ends_and_offers_the_code(): void
    {
        $campaign = new Fluent([
            'name' => 'Yılbaşı İndirimi', 'slug' => 'yilbasi', 'url' => 'https://shop.test/kampanyalar/yilbasi/', 'lead' => 'Tüm mumlarda %20 indirim.',
            'ends_at' => '2026-12-31', 'coupon_code' => 'YILBASI20', 'shape' => 'jar', 'tone' => 'amber',
        ]);

        $html = $this->squish((string) $this->blade('<x-campaign-card :campaign="$campaign" />', ['campaign' => $campaign]));

        $this->assertStringStartsWith('<article class="campaign-card" aria-labelledby="cp-yilbasi">', $html);
        $this->assertStringContainsString('31 Aralık’a kadar</p><h3 class="title-sm" id="cp-yilbasi">Yılbaşı İndirimi</h3><p class="text-secondary">Tüm mumlarda %20 indirim.</p>', $html);
        $this->assertStringContainsString('<div class="campaign-card__code"><span class="text-sm text-secondary">Kod</span><div class="copy-field"><span class="copy-field__value">YILBASI20</span>', $html);
        $this->assertStringContainsString('<a class="link-arrow" href="https://shop.test/kampanyalar/yilbasi/">İncele<svg', $html);

        $featured = $this->squish((string) $this->blade('<x-campaign-card :campaign="$campaign" featured />', ['campaign' => new Fluent([...$campaign->toArray(), 'ends_at' => '2027-09-30', 'coupon_code' => null])]));

        $this->assertStringStartsWith('<article class="campaign-card campaign-card--featured" aria-labelledby="cp-yilbasi">', $featured);
        $this->assertStringContainsString('30 Eylül’e kadar', $featured);
        $this->assertStringContainsString('<h2 class="title-lg" id="cp-yilbasi">', $featured);
        $this->assertStringContainsString('<div class="campaign-card__actions"><a class="button button--primary" href="https://shop.test/kampanyalar/yilbasi/">İncele', $featured);
        $this->assertStringNotContainsString('campaign-card__code', $featured);

        $this->blade('<x-campaign-card :campaign="$campaign" />', ['campaign' => new Fluent([...$campaign->toArray(), 'ends_at' => null])])
            ->assertSee('Süresiz');
    }

    public function test_a_coupon_carries_every_condition(): void
    {
        $coupon = new Fluent(['code' => 'HOSGELDIN15', 'type' => 'percent', 'value' => 15, 'source' => 'welcome', 'min_basket' => 50000, 'expires_at' => '2026-12-28']);

        $html = $this->squish((string) $this->blade('<x-coupon :coupon="$coupon" />', ['coupon' => $coupon]));

        $this->assertStringStartsWith('<article class="coupon" aria-labelledby="cpn-hosgeldin15"><div class="coupon__value"><p class="coupon__source">Hoş Geldin Hediyesi</p><h2 class="title-sm" id="cpn-hosgeldin15">%15 İndirim</h2>', $html);
        $this->assertStringContainsString("<ul class=\"coupon__terms\" role=\"list\"><li>En az 500,00\u{a0}TL</li></ul>", $html);
        $this->assertStringContainsString('Son gün 28 Aralık 2026 · 10 gün kaldı</p></div>', $html);
        $this->assertStringContainsString('<div class="copy-field"><span class="copy-field__value">HOSGELDIN15</span>', $html);
    }

    public function test_a_used_or_expired_coupon_is_muted(): void
    {
        $coupon = new Fluent(['code' => 'DOGUMGUNU', 'type' => 'amount', 'value' => 30000, 'source' => 'birthday', 'source_label' => null, 'expires_at' => '2026-11-30']);

        $used = (string) $this->blade('<x-coupon :coupon="$coupon" status="used" />', ['coupon' => $coupon]);

        $this->assertStringContainsString('<article class="coupon coupon--muted"', $used);
        $this->assertStringContainsString('<p class="coupon__source">Doğum Günü Hediyesi</p>', $used);
        $this->assertStringContainsString("300\u{a0}TL İndirim", $used);
        $this->assertStringContainsString('<span class="badge badge--outline">Kullanıldı</span>', $used);
        $this->assertStringNotContainsString('copy-field', $used);

        $this->blade('<x-coupon :coupon="$coupon" status="expired" />', ['coupon' => $coupon])
            ->assertSee('Süresi Doldu');

        $this->blade('<x-coupon :coupon="$coupon" />', ['coupon' => new Fluent(['code' => 'KARGO', 'type' => 'free_shipping', 'expires_at' => null])])
            ->assertSee('Ücretsiz Kargo')
            ->assertSee('Süresiz');
    }
}
