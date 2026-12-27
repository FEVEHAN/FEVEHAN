<?php

namespace Tests\Feature\CommerceComponents;

use Illuminate\Support\Fluent;
use Tests\TestCase;

class CheckoutPaymentShippingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    public function test_card_fields_are_never_posted(): void
    {
        $html = (string) $this->blade('<x-checkout.payment :total="301500" />');

        preg_match_all('/<input\b[^>]*data-payment-field="([a-z]+)"[^>]*>/', $html, $fields);

        $this->assertSame(['number', 'holder', 'expiry', 'cvc'], $fields[1]);
        foreach ($fields[0] as $field) {
            $this->assertDoesNotMatchRegularExpression('/\sname=/', $field);
            $this->assertMatchesRegularExpression('/\srequired[\s>]/', $field);
        }
        $this->assertStringContainsString('<input type="hidden" name="payment_token" value="">', $html);
        $this->assertStringContainsString('<div class="card-form" data-payment-fields>', $html);
        $this->assertStringContainsString('<span class="input-group__brand card-brand" aria-hidden="true"></span>', $html);
        $this->assertStringContainsString('<ul class="card-brands" role="list" aria-label="Kabul edilen kartlar">', $html);
    }

    public function test_the_methods_carry_the_transfer_discount_and_the_cash_on_delivery_fee(): void
    {
        $html = (string) $this->blade('<x-checkout.payment :total="301500" />');

        $this->assertStringContainsString('<span class="visually-hidden">Adım 5: </span>Ödeme Yöntemi</h2>', $html);
        $this->assertSame(3, substr_count($html, 'payment__method'));
        $this->assertMatchesRegularExpression('/value="card"[^>]*checked|checked[^>]*value="card"/', $html);
        $this->assertStringContainsString('−90,45'."\u{00A0}".'TL', $html);
        $this->assertStringContainsString('%3 indirim · 3 iş günü içinde ödeme', $html);
        $this->assertStringContainsString('Nakit veya kart · Hizmet bedeli 29,90'."\u{00A0}".'TL', $html);
        $this->assertStringContainsString('Kişiye özel ürünlerde ve 5.000'."\u{00A0}".'TL üzeri siparişlerde kullanılamaz.', $html);
        $this->assertStringContainsString('3 iş günü içinde ödemesi gelmeyen siparişler iptal edilir', $html);
        $this->assertStringContainsString('<div class="payment-panel payment-panel--transfer">', $html);
        $this->assertStringContainsString('<div class="payment-panel payment-panel--cod">', $html);
    }

    public function test_cash_on_delivery_is_closed_above_the_limit(): void
    {
        $html = (string) $this->blade('<x-checkout.payment :total="600000" value="cash_on_delivery" />');

        $this->assertMatchesRegularExpression('/<input[^>]*value="cash_on_delivery"[^>]*\sdisabled|<input[^>]*\sdisabled[^>]*value="cash_on_delivery"/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*value="card"[^>]*checked|<input[^>]*checked[^>]*value="card"/', $html);
    }

    public function test_the_payment_method_can_be_preselected_by_address(): void
    {
        request()->query->set('payment_method', 'bank_transfer');

        $html = (string) $this->blade('<x-checkout.payment :total="301500" />');

        $this->assertMatchesRegularExpression('/<input[^>]*value="bank_transfer"[^>]*checked|<input[^>]*checked[^>]*value="bank_transfer"/', $html);

        $unknown = (string) $this->blade('<x-checkout.payment :total="301500" value="crypto" />');

        $this->assertMatchesRegularExpression('/<input[^>]*value="card"[^>]*checked|<input[^>]*checked[^>]*value="card"/', $unknown);
    }

    public function test_saved_cards_open_the_new_card_fields_only_on_demand(): void
    {
        $cards = collect([new Fluent(['id' => 1, 'brand' => 'Bonus', 'last4' => '4242', 'exp_month' => 8, 'exp_year' => 2028, 'is_default' => true])]);

        $html = (string) $this->blade('<x-checkout.payment :total="301500" :cards="$cards" :points="1240" tier="Gümüş" />', ['cards' => $cards]);

        $this->assertStringContainsString('<legend class="fieldset__legend">Kart</legend>', $html);
        $this->assertStringContainsString('Bonus · •••• 4242', $html);
        $this->assertStringContainsString('Son kullanma 08/28 · iyzico’da saklanıyor.', $html);
        $this->assertStringContainsString('Yeni Kart ile Öde', $html);
        $this->assertStringContainsString('<div class="card-form card-form--new" data-payment-fields>', $html);
        $this->assertSame(4, substr_count($html, 'data-required-if="saved_card_id=new"'));
        preg_match_all('/<input\b[^>]*data-payment-field="[a-z]+"[^>]*>/', $html, $fields);
        foreach ($fields[0] as $field) {
            $this->assertDoesNotMatchRegularExpression('/\srequired[\s>]/', $field);
        }
        $this->assertStringContainsString('name="use_points"', $html);
    }

    public function test_installments_carry_their_totals(): void
    {
        $plans = [['count' => 1, 'total' => 301500], ['count' => 2, 'total' => 301500], ['count' => 6, 'total' => 319590]];

        $html = (string) $this->blade('<x-checkout.payment :total="301500" :installments="$plans" program="Bonus kart · Garanti BBVA" />', ['plans' => $plans]);

        $this->assertStringContainsString('<legend class="title-sm">Taksit Seçenekleri</legend>', $html);
        $this->assertStringContainsString('<p class="installments__program">Bonus kart · Garanti BBVA</p>', $html);
        $this->assertMatchesRegularExpression('/name="installments" value="1" data-total="3015.00"\s+checked>/', $html);
        $this->assertStringContainsString('<span>Tek Çekim <span class="installment__monthly"></span></span>', $html);
        $this->assertStringContainsString('<span>2 Taksit <span class="installment__monthly">2 × 1.507,50'."\u{00A0}".'TL</span></span>', $html);
        $this->assertStringContainsString('data-total="3195.90"', $html);
        $this->assertStringContainsString('<span class="installment__total">3.195,90'."\u{00A0}".'TL</span>', $html);
    }

    public function test_shipping_methods_carry_their_fee_for_the_live_total(): void
    {
        $methods = [
            ['value' => 'yurtici', 'title' => 'Yurtiçi Kargo', 'meta' => '18–19 Aralık arası teslim', 'fee' => 0],
            ['value' => 'mng', 'title' => 'MNG Kargo', 'meta' => 'Yarın, 18 Aralık’ta teslim', 'fee' => 4990],
            ['value' => 'pickup', 'title' => 'Teslimat Noktası', 'meta' => 'Kargomat veya şube, 7 gün bekler', 'fee' => 0],
        ];
        $points = ['kadikoy-1' => 'Kadıköy Moda Kargomatı · 350 m'];

        $html = (string) $this->blade('<x-checkout.shipping :methods="$methods" :pickup-points="$points" gift-message="Mutlu yıllar!" :season="false" wire:model.live="shippingMethod" />', ['methods' => $methods, 'points' => $points]);

        $this->assertStringContainsString('<span class="visually-hidden">Adım 4: </span>Kargo</h2>', $html);
        $this->assertMatchesRegularExpression('/name="shipping_method" value="yurtici"\s+checked\s+data-fee="0.00" wire:model.live="shippingMethod">/', $html);
        $this->assertStringContainsString('data-fee="49.90"', $html);
        $this->assertStringContainsString('<span class="option-card__price option-card__price--free">Ücretsiz</span>', $html);
        $this->assertStringContainsString('<span class="option-card__price">49,90'."\u{00A0}".'TL</span>', $html);
        $this->assertStringContainsString('#map-pin"></use></svg>Teslimat Noktası</span>', $html);
        $this->assertStringContainsString('<div class="pickup-panel">', $html);
        $this->assertStringContainsString('data-required-if="shipping_method=pickup"', $html);
        $this->assertStringContainsString('<option value="">Nokta Seçin</option>', $html);
        $this->assertMatchesRegularExpression('/<input class="choice__input personalize__toggle" type="checkbox" name="gift_wrap"\s+checked\s+aria-describedby="gift-wrap-tip"\s*>/', $html);
        $this->assertStringContainsString('name="gift_message"', $html);
        $this->assertStringContainsString('Mutlu yıllar!', $html);
        $this->assertStringContainsString('name="gift_receipt_email"', $html);
        $this->assertStringNotContainsString('<section class="form-section" aria-labelledby="co-shipping" wire:model', $html);
    }

    public function test_shipping_without_pickup_has_no_pickup_panel(): void
    {
        $methods = [['value' => 'aras', 'title' => 'Aras Kargo', 'meta' => null, 'fee' => 0]];

        $html = (string) $this->blade('<x-checkout.shipping :methods="$methods" :season="false" />', ['methods' => $methods]);

        $this->assertStringNotContainsString('pickup-panel', $html);
        $this->assertStringNotContainsString('option-card__meta', $html);
    }
}
