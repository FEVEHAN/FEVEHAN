<?php

namespace Tests\Feature\Components;

class ChoiceTest extends ComponentTestCase
{
    /**
     * @param  array<string, mixed>  $input
     */
    private function withOldInput(array $input): void
    {
        $session = $this->app['session.store'];
        $session->put('_old_input', $input);
        request()->setLaravelSession($session);
    }

    public function test_a_choice_with_its_count_and_the_data_hook_on_the_label(): void
    {
        $this->assertRendersAs(
            '<label class="choice" data-empty><input class="choice__input" type="checkbox" name="family[]" value="woody"><span class="choice__text">Odunsu</span><span class="choice__count">0</span></label>',
            '<x-choice label="Odunsu" name="family[]" value="woody" :count="0" data-empty />',
        );
    }

    public function test_a_required_consent_keeps_its_error_message_on_the_box(): void
    {
        $this->assertRendersAs(
            '<label class="choice choice--compact"><input class="choice__input" type="checkbox" name="accept_terms" value="1" id="consent" required data-error="Devam etmek için sözleşmeleri onaylayın."><span class="choice__text">Ön bilgilendirme formunu ve mesafeli satış sözleşmesini okudum, onaylıyorum.</span></label>',
            '<x-choice label="Ön bilgilendirme formunu ve mesafeli satış sözleşmesini okudum, onaylıyorum." name="accept_terms" value="1" id="consent" required data-error="Devam etmek için sözleşmeleri onaylayın." compact />',
        );
    }

    public function test_a_choice_with_a_hint_and_a_price_hook(): void
    {
        $this->assertRendersAs(
            '<label class="choice"><input class="choice__input" type="checkbox" name="bundle[]" value="amber-ve-sedir-dolum" data-price="790"><span class="choice__text">Amber ve Sedir Dolum<span class="choice__hint">Difüzör Dolumu · 250 ml · 790,00 TL · Difüzörünüz varsa</span></span></label>',
            '<x-choice label="Amber ve Sedir Dolum" name="bundle[]" value="amber-ve-sedir-dolum" hint="Difüzör Dolumu · 250 ml · 790,00 TL · Difüzörünüz varsa" data-price="790" />',
        );
    }

    public function test_a_choice_with_a_tip_is_described_by_it(): void
    {
        $this->assertRendersAs(
            '<div class="choice-tip"><label class="choice"><input class="choice__input" type="checkbox" name="marketing_consent" aria-describedby="marketing-consent-tip"><span class="choice__text"><span id="marketing-consent-tip-for">Kampanya ve yeniliklerden e-posta ve SMS ile haberdar olmak istiyorum.</span></span></label>'
            .'<details class="toggletip" data-dismissible data-toggletip><summary class="toggletip__trigger" aria-labelledby="marketing-consent-tip-name marketing-consent-tip-for"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#help"/></svg><span class="visually-hidden" id="marketing-consent-tip-name">Açıklama</span></summary>'
            .'<div class="toggletip__content" role="note" id="marketing-consent-tip">İstediğiniz zaman vazgeçebilirsiniz.</div></details></div>',
            '<x-choice label="Kampanya ve yeniliklerden e-posta ve SMS ile haberdar olmak istiyorum." name="marketing_consent" tip="İstediğiniz zaman vazgeçebilirsiniz." />',
        );
    }

    public function test_a_radio_an_indeterminate_box_and_livewire_on_the_box(): void
    {
        $this->assertRendersAs(
            '<label class="choice"><input class="choice__input" type="radio" name="address" value="home" checked wire:model.live="address"><span class="choice__text">Ev</span></label>',
            '<x-choice type="radio" label="Ev" name="address" value="home" checked wire:model.live="address" />',
        );

        $this->assertRendersAs(
            '<label class="choice"><input class="choice__input" type="checkbox" name="all" disabled data-indeterminate><span class="choice__text">Tümü</span></label>',
            '<x-choice label="Tümü" name="all" disabled indeterminate />',
        );
    }

    public function test_the_sent_value_wins_over_checked(): void
    {
        $this->withOldInput(['family' => ['floral'], 'newsletter' => 'on']);

        $this->assertStringNotContainsString('checked', $this->render('<x-choice label="Odunsu" name="family[]" value="woody" checked />'));
        $this->assertStringContainsString('value="floral" checked>', $this->render('<x-choice label="Çiçeksi" name="family[]" value="floral" />'));
        $this->assertStringContainsString('name="newsletter" checked>', $this->render('<x-choice label="Bülten" name="newsletter" />'));
    }

    public function test_a_switch(): void
    {
        $this->assertRendersAs(
            '<label class="switch"><span class="switch__text"><span>Zorunlu çerezler</span><span class="choice__hint">Sepet, oturum ve güvenlik için gerekli; kapatılamaz.</span></span><input class="switch__input" type="checkbox" role="switch" name="necessary" value="1" checked disabled></label>',
            '<x-switch label="Zorunlu çerezler" name="necessary" hint="Sepet, oturum ve güvenlik için gerekli; kapatılamaz." checked disabled />',
        );

        $this->assertRendersAs(
            '<label class="switch"><span class="switch__text"><span>Analiz çerezleri</span></span><input class="switch__input" type="checkbox" role="switch" name="analytics" value="1" id="cookie-analytics" wire:model.live="analytics"></label>',
            '<x-switch label="Analiz çerezleri" name="analytics" id="cookie-analytics" wire:model.live="analytics" />',
        );
    }

    public function test_a_segmented_choice(): void
    {
        $this->assertRendersAs(
            '<fieldset class="fieldset"><legend class="visually-hidden">Fatura Türü</legend><div class="segmented segmented--block">'
            .'<label class="segmented__item"><input class="segmented__input billing__type" type="radio" name="billing_type" value="individual" checked><span class="segmented__label">Bireysel</span></label>'
            .'<label class="segmented__item"><input class="segmented__input billing__type" type="radio" name="billing_type" value="corporate"><span class="segmented__label">Kurumsal</span></label></div></fieldset>',
            '<x-segmented name="billing_type" legend="Fatura Türü" hide-legend input-class="billing__type" :options="[\'individual\' => \'Bireysel\', \'corporate\' => \'Kurumsal\']" value="individual" />',
        );
    }

    public function test_a_segmented_choice_takes_the_sent_value_and_binds_every_radio(): void
    {
        $this->withOldInput(['billing_type' => 'corporate']);

        $html = $this->render('<x-segmented name="billing_type" legend="Fatura Türü" :block="false" :options="[\'individual\' => \'Bireysel\', \'corporate\' => \'Kurumsal\']" wire:model.live="billingType" />');

        $this->assertStringContainsString('<legend class="fieldset__legend">Fatura Türü</legend><div class="segmented">', $html);
        $this->assertStringContainsString('value="individual" wire:model.live="billingType">', $html);
        $this->assertStringContainsString('value="corporate" checked wire:model.live="billingType">', $html);
    }

    public function test_detailed_options_with_their_variant_hooks_and_a_sold_out_size(): void
    {
        $this->assertRendersAs(
            '<fieldset class="buy-box__section" id="size-choice"><legend class="buy-box__label"><span>Boyut <span class="buy-box__label-value">Orta</span></span></legend><div class="option-group option-group--detailed">'
            .'<div class="option"><input class="option__input" type="radio" name="size" id="size-0" value="small" data-variant-price="590,00 TL" data-variant-left="910,00 TL"><label class="option__label" for="size-0"><span class="option__name">Küçük</span><span class="option__meta">90 g · 20 saat</span><span class="option__price">590,00 TL</span></label></div>'
            .'<div class="option"><input class="option__input" type="radio" name="size" id="size-1" value="medium" checked data-variant-price="1.250,00 TL" data-variant-left="250,00 TL"><label class="option__label" for="size-1"><span class="option__name">Orta</span><span class="option__meta">220 g · 45 saat</span><span class="option__price">1.250,00 TL</span></label></div>'
            .'<div class="option option--unavailable"><input class="option__input" type="radio" name="size" id="size-2" value="large" data-variant-price="2.190,00 TL" data-variant-left="0,00 TL"><label class="option__label" for="size-2"><span class="option__name">Büyük</span><span class="option__meta">450 g · 90 saat</span><span class="option__price">2.190,00 TL</span><span class="option__stock">Tükendi<span class="visually-hidden">, gelince haber verebiliriz</span></span></label></div>'
            .'</div></fieldset>',
            '<x-options id="size-choice" name="size" legend="Boyut" legend-value="Orta" :items="$items" :values="[\'small\', \'medium\', \'large\']" :checked="1" />',
            ['items' => [
                ['label' => 'Küçük', 'meta' => '90 g · 20 saat', 'variant' => ['price' => '590,00 TL', 'left' => '910,00 TL']],
                ['Orta', '220 g · 45 saat', null, ['price' => '1.250,00 TL', 'left' => '250,00 TL']],
                (object) ['label' => 'Büyük', 'meta' => '450 g · 90 saat', 'state' => 'unavailable', 'variant' => ['price' => '2.190,00 TL', 'left' => '0,00 TL']],
            ]],
        );
    }

    public function test_grid_options_and_the_sent_amount(): void
    {
        $this->withOldInput(['amount' => '1500']);

        $html = $this->render('<x-options name="amount" legend="Tutar" grid :items="[\'500 TL\', \'1.000 TL\', \'1.500 TL\']" :values="[500, 1000, 1500]" :checked="1" form="gift-form" wire:model="amount" />');

        $this->assertStringStartsWith('<fieldset class="buy-box__section"><legend class="buy-box__label"><span>Tutar</span></legend><div class="option-group option-group--grid">', $html);
        $this->assertStringContainsString('<div class="option"><input class="option__input" type="radio" name="amount" id="amount-0" value="500" form="gift-form" wire:model="amount"><label class="option__label" for="amount-0"><span class="option__name">500 TL</span></label></div>', $html);
        $this->assertStringContainsString('id="amount-1" value="1000" form="gift-form"', $html);
        $this->assertStringContainsString('id="amount-2" value="1500" checked form="gift-form"', $html);
    }

    public function test_variant_links_point_to_sibling_pages(): void
    {
        $this->assertRendersAs(
            '<div class="buy-box__section" role="group" aria-labelledby="scent-label"><p class="buy-box__label" id="scent-label"><span>Koku <span class="buy-box__label-value">Amber ve Sedir</span></span></p><ul class="variant-links" role="list">'
            .'<li><a class="variant-link" href="/mum/amber-ve-sedir" aria-current="page"><span class="variant-link__media" aria-hidden="true"><span class="mockup mockup--jar mockup--wax"><i></i></span></span><span class="variant-link__text"><span class="variant-link__name">Amber ve Sedir</span><span class="variant-link__meta">Odunsu</span></span></a></li>'
            .'<li><a class="variant-link" href="/mum/siyah-tutun"><span class="variant-link__media" aria-hidden="true"><span class="mockup mockup--jar mockup--ink"><i></i></span></span><span class="variant-link__text"><span class="variant-link__name">Siyah Tütün</span><span class="variant-link__meta">Tükendi</span></span></a></li>'
            .'</ul></div>',
            '<x-variant-links id="scent-label" label="Koku" :products="$products" :current="$products[0]" />',
            ['products' => [
                ['id' => 1, 'name' => 'Amber ve Sedir', 'url' => '/mum/amber-ve-sedir', 'shape' => 'jar', 'tone' => 'wax', 'meta' => 'Odunsu'],
                ['id' => 2, 'name' => 'Siyah Tütün', 'href' => '/mum/siyah-tutun', 'shape' => 'jar', 'tone' => 'ink', 'meta' => 'İsli', 'in_stock' => false],
            ]],
        );
    }

    public function test_more_scents_than_the_list_holds_end_with_their_number(): void
    {
        $html = (string) $this->blade('<x-variant-links label="Koku" :products="$products" />', ['products' => [
            ['name' => 'Amber ve Sedir', 'url' => '/mum/amber-ve-sedir', 'current' => true],
            ['more' => 3, 'url' => '/mum'],
        ]]);

        $this->assertStringContainsString('<a class="variant-link variant-link--more" href="/mum">', $html);
        $this->assertStringContainsString('+3 Koku', $html);
        $this->assertSame(1, substr_count($html, 'variant-link__media'));
    }

    public function test_option_cards_for_shipping_and_payment(): void
    {
        $this->assertRendersAs(
            '<label class="option-card"><input class="choice__input option-card__input" type="radio" name="shipping_method" value="yurtici" checked data-fee="0.00"><span class="option-card__body"><span class="option-card__header"><span class="option-card__title"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#truck"/></svg>Yurtiçi Kargo</span><span class="option-card__price option-card__price--free">Ücretsiz</span></span><span class="option-card__meta">18–19 Aralık arası teslim</span></span></label>',
            '<x-option-card name="shipping_method" value="yurtici" title="Yurtiçi Kargo" icon="truck" price="Ücretsiz" meta="18–19 Aralık arası teslim" checked data-fee="0.00" />',
        );

        $this->assertRendersAs(
            '<label class="option-card"><input class="choice__input option-card__input" type="radio" name="shipping_method" value="mng" data-fee="49.90"><span class="option-card__body"><span class="option-card__header"><span class="option-card__title"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#truck"/></svg>MNG Kargo</span><span class="option-card__price">49,90 TL</span></span><span class="option-card__meta">Yarın, 18 Aralık’ta teslim</span></span></label>',
            '<x-option-card name="shipping_method" value="mng" title="MNG Kargo" icon="truck" price="49,90 TL" meta="Yarın, 18 Aralık’ta teslim" data-fee="49.90" />',
        );

        $this->assertRendersAs(
            '<label class="option-card"><input class="choice__input option-card__input payment__method" type="radio" name="payment_method" value="card" checked wire:model.live="method"><span class="option-card__body"><span class="option-card__header"><span class="option-card__title"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#card"/></svg>Kredi veya Banka Kartı</span></span><span class="option-card__meta">Visa, Mastercard, Troy, American Express · 3D Secure</span><span class="option-card__extra">Taksit seçenekleri</span></span></label>',
            '<x-option-card name="payment_method" value="card" title="Kredi veya Banka Kartı" icon="card" meta="Visa, Mastercard, Troy, American Express · 3D Secure" input-class="payment__method" checked wire:model.live="method">Taksit seçenekleri</x-option-card>',
        );
    }

    public function test_a_swatch(): void
    {
        $this->assertRendersAs(
            '<label class="swatch"><input class="swatch__input" type="radio" name="sg-sw" value="woody" checked><span class="swatch__dot swatch--woody"></span><span class="visually-hidden">Odunsu</span></label>',
            '<x-swatch name="sg-sw" value="woody" label="Odunsu" family="woody" checked />',
        );
    }

    public function test_the_quantity_buttons_are_named_after_the_label(): void
    {
        $this->assertRendersAs(
            '<div class="quantity quantity--sm" data-quantity><button class="quantity__button js-only" type="button" data-step="-1" aria-label="Amber ve Sedir adedi azalt"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#minus"/></svg></button>'
            .'<input class="quantity__input" type="number" inputmode="numeric" name="items[amber-ve-sedir][quantity]" min="1" max="10" value="2" aria-label="Amber ve Sedir adedi">'
            .'<button class="quantity__button js-only" type="button" data-step="1" aria-label="Amber ve Sedir adedi artır"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#plus"/></svg></button></div>',
            '<x-quantity name="items[amber-ve-sedir][quantity]" :value="2" size="sm" label="Amber ve Sedir adedi" />',
        );
    }

    public function test_the_quantity_buttons_stop_at_their_limits(): void
    {
        $html = $this->render('<x-quantity :value="1" :max="1" id="qty" wire:model.live.debounce.400ms="quantity" />');

        $this->assertStringContainsString('data-step="-1" aria-label="Adet azalt" disabled>', $html);
        $this->assertStringContainsString('<input class="quantity__input" id="qty" type="number" inputmode="numeric" name="quantity" min="1" max="1" value="1" aria-label="Adet" wire:model.live.debounce.400ms="quantity">', $html);
        $this->assertStringContainsString('data-step="1" aria-label="Adet artır" disabled>', $html);
    }

    public function test_the_quantity_in_english(): void
    {
        $this->useEnglish();

        $html = $this->render('<x-quantity label="Amber and Cedar quantity" />');

        $this->assertStringContainsString('aria-label="Decrease Amber and Cedar quantity"', $html);
        $this->assertStringContainsString('aria-label="Increase Amber and Cedar quantity"', $html);
    }

    public function test_the_star_input_starts_at_five_in_its_fieldset(): void
    {
        $star = fn (int $stars, bool $checked = false): string => '<input class="star-input__input" type="radio" name="delivery_rating" id="dl-star-'.$stars.'" value="'.$stars.'"'.($checked ? ' checked' : '').'>'
            .'<label class="star-input__label" for="dl-star-'.$stars.'"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#star"/></svg><span class="visually-hidden">'.$stars.' yıldız</span></label>';

        $this->assertRendersAs(
            '<fieldset class="fieldset"><legend class="fieldset__legend">Kargo ve Teslimat</legend><div class="star-input">'
            .$star(1).$star(2).$star(3).$star(4).$star(5, true).'</div></fieldset>',
            '<x-star-input name="delivery_rating" prefix="dl-star" legend="Kargo ve Teslimat" />',
        );

        $this->assertStringContainsString('<legend class="fieldset__legend">Puanınız</legend>', $this->render('<x-star-input />'));
    }

    public function test_the_star_input_without_a_legend_or_a_rating(): void
    {
        $html = $this->render('<x-star-input name="rating" prefix="rv-yesil-incir" :legend="false" :value="false" wire:model="rating" />');

        $this->assertStringStartsWith('<div class="star-input"><input class="star-input__input" type="radio" name="rating" id="rv-yesil-incir-1" value="1" wire:model="rating">', $html);
        $this->assertStringNotContainsString('checked', $html);
        $this->assertStringNotContainsString('fieldset', $html);
    }

    public function test_the_star_input_marks_the_group_invalid(): void
    {
        $this->withViewErrors(['rating' => 'Puan seçin.']);

        $html = $this->render('<x-star-input hide-legend />');

        $this->assertStringStartsWith('<fieldset class="fieldset" role="radiogroup" aria-invalid="true"><legend class="visually-hidden">Puanınız</legend>', $html);
    }

    public function test_the_star_input_takes_the_rating_from_the_link(): void
    {
        $this->withOldInput(['rating' => '3']);

        $this->assertStringContainsString('id="star-3" value="3" checked>', $this->render('<x-star-input />'));
    }

    public function test_the_day_picker_reads_as_calendar_sheets(): void
    {
        $this->assertRendersAs(
            '<fieldset class="fieldset"><legend class="fieldset__legend">Teslim Günü <span class="field__optional">(isteğe bağlı)</span></legend><div class="day-picker">'
            .'<label class="day" data-tooltip="Bugün kargoda; 18–19 Aralık’ta teslim."><input class="day__input" type="radio" name="delivery_day" value="" checked><span class="day__body"><span class="day__icon" aria-hidden="true"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#truck"/></svg></span><span class="day__label">En Erken</span><span class="visually-hidden">. Bugün kargoda; 18–19 Aralık’ta teslim.</span></span></label>'
            .'<label class="day"><input class="day__input" type="radio" name="delivery_day" value="2026-12-19"><span class="day__body"><span class="day__top" aria-hidden="true" data-i18n-context="gün">Cmt</span><span class="day__date" aria-hidden="true">19</span><span class="day__bottom" aria-hidden="true" data-i18n-context="ay">Ara</span><span class="visually-hidden">Cumartesi, 19 Aralık</span></span></label>'
            .'<label class="day" data-tooltip="Pazar günü teslimat yok."><input class="day__input" type="radio" name="delivery_day" value="2026-12-20" disabled><span class="day__body"><span class="day__top" aria-hidden="true" data-i18n-context="gün">Paz</span><span class="day__date" aria-hidden="true">20</span><span class="day__bottom" aria-hidden="true" data-i18n-context="ay">Ara</span><span class="visually-hidden">Pazar, 20 Aralık</span><span class="visually-hidden">. Pazar günü teslimat yok.</span></span></label>'
            .'<label class="day"><input class="day__input" type="radio" name="delivery_day" value="2026-12-21"><span class="day__body"><span class="day__top" aria-hidden="true" data-i18n-context="gün">Pzt</span><span class="day__date" aria-hidden="true">21</span><span class="day__bottom" aria-hidden="true" data-i18n-context="ay">Ara</span><span class="visually-hidden">Pazartesi, 21 Aralık</span></span></label>'
            .'</div></fieldset>',
            '<x-day-picker name="delivery_day" legend="Teslim Günü" :days="$days" />',
            ['days' => [
                ['value' => '', 'label' => 'En Erken', 'icon' => 'truck', 'tip' => 'Bugün kargoda; 18–19 Aralık’ta teslim.'],
                ['value' => '2026-12-19'],
                ['value' => '2026-12-20', 'closed' => true, 'tip' => 'Pazar günü teslimat yok.'],
                ['value' => '2026-12-21'],
            ]],
        );
    }

    public function test_the_day_picker_in_english_and_the_sent_day(): void
    {
        $this->useEnglish();
        $this->withOldInput(['delivery_day' => '2026-12-21']);

        $html = $this->render('<x-day-picker name="delivery_day" legend="Delivery Day" :optional="false" :days="[[\'value\' => \'\', \'label\' => \'Earliest\'], [\'value\' => \'2026-12-21\']]" wire:model="day" />');

        $this->assertStringContainsString('<legend class="fieldset__legend">Delivery Day</legend>', $html);
        $this->assertStringContainsString('value="" wire:model="day"><span class="day__body"><span class="day__icon" aria-hidden="true"><svg class="icon icon--sm" aria-hidden="true"><use href="'.asset('assets/icons.svg').'#calendar"></use></svg>', $html);
        $this->assertStringContainsString('value="2026-12-21" checked wire:model="day">', $html);
        $this->assertStringContainsString('data-i18n-context="gün">Mon</span>', $html);
        $this->assertStringContainsString('data-i18n-context="ay">Dec</span>', $html);
        $this->assertStringContainsString('<span class="visually-hidden">Monday, 21 December</span>', $html);
    }
}
