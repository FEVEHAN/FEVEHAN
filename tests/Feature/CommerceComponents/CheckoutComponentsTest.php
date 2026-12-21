<?php

namespace Tests\Feature\CommerceComponents;

use Illuminate\Support\Fluent;
use Tests\TestCase;

class CheckoutComponentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    public function test_card_brands_list_every_brand_and_mark_the_detected_one(): void
    {
        $html = (string) $this->blade('<x-card-brands detected="VISA" />');

        $this->assertStringStartsWith('<ul class="card-brands" role="list" aria-label="Kabul edilen kartlar">', $html);
        $this->assertStringContainsString('#visa"></use></svg><span class="visually-hidden">Visa, kart numaranızdan tanındı.</span></li>', $html);
        $this->assertStringContainsString('data-card-brand="AMEX"><svg class="card-brand__mark" aria-hidden="true"><use href="'.asset('assets/payments.svg').'#amex"></use></svg><span class="visually-hidden">American Express</span></li>', $html);
        $this->assertSame(4, substr_count($html, '<li class="card-brand'));
    }

    public function test_express_pay_submits_the_checkout_form_with_the_wallet_code(): void
    {
        $html = (string) $this->blade('<x-checkout.express-pay />');

        $this->assertStringContainsString('<p class="express-pay__title">Hızlı Ödeme</p>', $html);
        $this->assertStringContainsString('name="express" value="masterpass" form="checkout-form"', $html);
        $this->assertStringContainsString('aria-label="BKM Express ile Öde"><span translate="no">BKM Express</span></button>', $html);
        $this->assertStringContainsString('<p class="divider divider--text"><span>ya da</span></p>', $html);
        $this->assertStringNotContainsString('formaction', $html);
        $this->assertSame(['masterpass', 'bkm', 'iyzico'], $this->values($html, 'express'));
    }

    public function test_express_pay_after_the_cart_button_posts_the_cart_to_checkout(): void
    {
        $html = (string) $this->blade('<x-checkout.express-pay after form="cart-form" :wallets="[\'iyzico\', \'masterpass\']" />');

        $this->assertStringContainsString('<div class="express-pay express-pay--after">', $html);
        $this->assertStringContainsString('<p class="divider divider--text"><span>ya da hızlı öde</span></p>', $html);
        $this->assertStringContainsString('form="cart-form" formaction="'.route('checkout').'"', $html);
        $this->assertStringNotContainsString('express-pay__title', $html);
        $this->assertSame(['masterpass', 'iyzico'], $this->values($html, 'express'));
    }

    public function test_place_order_for_a_guest_accepts_the_membership_agreement_too(): void
    {
        $html = (string) $this->blade('<x-checkout.place-order :total="301500" />');

        $this->assertStringContainsString('<a href="'.route('membership-agreement').'" data-dialog="membership-dialog" aria-haspopup="dialog">üyelik sözleşmesini</a>', $html);
        $this->assertStringContainsString('<a href="'.route('pre-information').'" data-dialog="contract-dialog" aria-haspopup="dialog">ön bilgilendirme formunu</a>', $html);
        $this->assertStringContainsString('name="accept_terms" value="1" id="consent" required', $html);
        $this->assertStringContainsString('data-error="Devam etmek için sözleşmeleri onaylayın."', $html);
        $this->assertStringContainsString('Ön bilgilendirme formunu, mesafeli satış ve üyelik sözleşmelerini okudum, onaylıyorum.', $html);
        $this->assertStringContainsString('<span data-checkout-submit>Siparişi Onayla ve Öde · 3.015,00'."\u{00A0}".'TL</span>', $html);
        $this->assertStringContainsString('<a href="'.route('privacy').'">KVKK Aydınlatma Metni</a>', $html);
        $this->assertStringNotContainsString('checked', $html);
        $this->assertStringNotContainsString('aria-invalid', $html);
    }

    public function test_place_order_shows_the_consent_error(): void
    {
        $html = (string) $this->blade('<x-checkout.place-order :total="301500" :membership="false" errors />');

        $this->assertStringContainsString('aria-invalid="true" aria-describedby="consent-error"', $html);
        $this->assertStringContainsString('<span class="field__message field__message--error" id="consent-error">', $html);
        $this->assertStringContainsString('Ön bilgilendirme formunu ve mesafeli satış sözleşmesini okudum, onaylıyorum.', $html);
        $this->assertStringNotContainsString('membership-dialog', $html);
    }

    public function test_place_order_on_the_payment_link_pays_without_membership(): void
    {
        $html = (string) $this->blade('<x-checkout.place-order :total="301500" pay />');

        $this->assertStringContainsString('Siparişinizi ödemeden önce', $html);
        $this->assertStringContainsString('<span data-checkout-submit>Öde · 3.015,00'."\u{00A0}".'TL</span>', $html);
        $this->assertStringContainsString('<p class="place-order__note">Onayınızdan sonra bankanızın 3D Secure ekranı açılır.</p>', $html);
        $this->assertStringNotContainsString('membership-dialog', $html);
    }

    public function test_transfer_details_follow_the_order_a_bank_app_asks_for(): void
    {
        $order = new Fluent(['number' => 'ORD-2026-000319', 'grand_total' => 292455, 'payable_amount' => 292455]);

        $html = (string) $this->blade('<x-transfer-details :order="$order" />', ['order' => $order]);

        $this->assertStringStartsWith('<section class="transfer-pay" aria-labelledby="bank-title">', $html);
        $this->assertSame(['tr-iban', 'tr-holder', 'tr-amount', 'tr-ref'], $this->stepIds($html));
        $this->assertStringContainsString('data-copy="TR00 0000 0000 0000 0000 0000 00"', $html);
        $this->assertStringContainsString('aria-label="Deneme Bankası IBAN kopyala"', $html);
        $this->assertStringContainsString('Size uygun bankayı seçin; iki hesap da FEVEHAN AŞ adınadır.', $html);
        $this->assertStringContainsString('<div class="copy-field copy-field--long copy-field--text"><span class="copy-field__value">FEVEHAN AŞ</span>', $html);
        $this->assertStringContainsString('<span class="copy-field__value"><strong>2.924,55'."\u{00A0}".'TL</strong></span>', $html);
        $this->assertStringContainsString('data-copy="2.924,55"', $html);
        $this->assertStringContainsString('data-copy="ORD-2026-000319"', $html);
        $this->assertMatchesRegularExpression('/<a class="button button--tertiary button--sm"[^>]*(rel="noopener"[^>]*href="https:\/\/wa\.me\/908500000000"|href="https:\/\/wa\.me\/908500000000"[^>]*rel="noopener")/', $html);
        $this->assertStringContainsString('#whatsapp"></use></svg>WhatsApp</a>', $html);
        $this->assertStringContainsString('href="tel:+908500000000"', $html);
        $this->assertStringContainsString('0850'."\u{00A0}".'000'."\u{00A0}".'00'."\u{00A0}".'00', $html);
    }

    public function test_address_fields_list_the_chosen_province_district_and_place(): void
    {
        $address = new Fluent(['first_name' => 'Elif', 'last_name' => 'Demir', 'city_id' => 34, 'district_id' => 1421, 'place_id' => 40512, 'line' => 'Moda Cad. No.: 12 D.: 4']);

        $html = (string) $this->blade('<x-address-fields prefix="ship" :address="$address" />', ['address' => $address]);

        $this->assertStringContainsString('name="shipping[first_name]"', $html);
        $this->assertStringContainsString('autocomplete="shipping given-name"', $html);
        $this->assertStringContainsString('value="Elif"', $html);
        $this->assertStringContainsString('<div class="address" data-address data-address-endpoint="/adres">', $html);
        $this->assertStringContainsString('data-address-locate="/adres/konum/"', $html);
        $this->assertStringContainsString('aria-describedby="ship-locate-status"', $html);
        $this->assertMatchesRegularExpression('/<select class="select" id="ship-city" name="shipping\[city_id\]" autocomplete="shipping address-level1"\s+required\s+data-address-city data-combobox/', $html);
        $this->assertMatchesRegularExpression('/<option value="34"\s+selected\s+translate="no">İstanbul<\/option>/', $html);
        $this->assertMatchesRegularExpression('/<option value="1421"\s+selected\s+translate="no">Kadıköy<\/option>/', $html);
        $this->assertMatchesRegularExpression('/<option value="40512"\s+selected\s+translate="no" data-postal="34710">Caferağa<\/option>/', $html);
        $this->assertStringContainsString('Posta kodu: <strong translate="no" data-address-postal-code>34710</strong>', $html);
        $this->assertStringNotContainsString(' hidden>Posta kodu', $html);
        $this->assertStringContainsString('name="shipping[address_line]"', $html);
        $this->assertStringContainsString('>Moda Cad. No.: 12 D.: 4</textarea>', $html);
        $this->assertSame(81, substr_count($html, 'translate="no">', strpos($html, 'ship-city'), strpos($html, 'ship-district') - strpos($html, 'ship-city')));
    }

    public function test_a_blank_billing_address_waits_for_the_province(): void
    {
        $html = (string) $this->blade('<x-address-fields prefix="bill" required-if="!billing_same_as_shipping" blank />');

        $this->assertStringNotContainsString('data-address-locate', $html);
        $this->assertStringNotContainsString(' required', $html);
        $this->assertSame(6, substr_count($html, 'data-required-if="!billing_same_as_shipping"'));
        $this->assertStringContainsString('autocomplete="billing address-level2"', $html);
        $this->assertMatchesRegularExpression('/id="bill-district"[^>]*\sdisabled\s/', $html);
        $this->assertMatchesRegularExpression('/id="bill-neighborhood"[^>]*\sdisabled\s/', $html);
        $this->assertStringContainsString('>Önce İl Seçin</option>', $html);
        $this->assertStringContainsString('>Önce İlçe Seçin</option>', $html);
        $this->assertMatchesRegularExpression('/<p class="address__postal" data-address-postal aria-live="polite"\s+hidden\s*>/', $html);
    }

    public function test_the_account_address_form_writes_plain_names_and_the_title(): void
    {
        $html = (string) $this->blade('<x-address-fields prefix="addr" title />');

        $this->assertStringContainsString('name="city_id"', $html);
        $this->assertStringContainsString('name="neighborhood_id"', $html);
        $this->assertStringContainsString('autocomplete="address-level1"', $html);
        $this->assertStringContainsString('name="label"', $html);
        $this->assertStringContainsString('Örnek: Ev, İş', $html);
        $this->assertStringContainsString('data-address-locate', $html);
    }

    public function test_billing_opens_corporate_fields_and_another_address_with_css(): void
    {
        $html = (string) $this->blade('<x-checkout.billing />');

        $this->assertStringStartsWith('<section class="form-section billing" aria-labelledby="co-billing">', trim($html));
        $this->assertStringContainsString('<span class="visually-hidden">Adım 3: </span>Fatura</h2>', $html);
        $this->assertMatchesRegularExpression('/<input class="segmented__input billing__type" type="radio" name="billing_type" value="individual"\s+checked>/', $html);
        $this->assertMatchesRegularExpression('/<input class="choice__input billing__same" type="checkbox" name="billing_same_as_shipping"\s+checked\s*>/', $html);
        $this->assertSame(3, substr_count($html, 'data-required-if="billing_type=corporate"'));
        $this->assertStringContainsString('data-validate="tax-id"', $html);
        $this->assertStringContainsString('data-validate="national-id"', $html);
        $this->assertStringContainsString('Boş bırakırsanız fatura 11111111111 ile kesilir.', $html);
        $this->assertStringContainsString('name="billing[e_invoice]"', $html);
        $this->assertStringContainsString('<div class="billing__address">', $html);
        $this->assertStringContainsString('name="billing[city_id]"', $html);
    }

    /**
     * @return list<string>
     */
    private function values(string $html, string $name): array
    {
        preg_match_all('/name="'.preg_quote($name, '/').'" value="([^"]*)"/', $html, $matches);

        return $matches[1];
    }

    /**
     * @return list<string>
     */
    private function stepIds(string $html): array
    {
        preg_match_all('/<span class="transfer-step__label" id="([^"]+)">/', $html, $matches);

        return $matches[1];
    }
}
