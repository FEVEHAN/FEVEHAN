<?php

namespace Tests\Feature\Components;

use InvalidArgumentException;

class FieldTest extends ComponentTestCase
{
    /**
     * A failed request's input, as old() reads it on the next page.
     *
     * @param  array<string, mixed>  $input
     */
    private function withOldInput(array $input): void
    {
        $session = $this->app['session.store'];
        $session->put('_old_input', $input);
        request()->setLaravelSession($session);
    }

    public function test_a_text_field_floats_its_label_and_describes_the_input(): void
    {
        $this->assertRendersAs(
            '<div class="field field--float"><div class="field__box"><label class="field__label" for="reg-email" id="reg-email-label">E-posta <span class="field__required" aria-hidden="true">*</span></label>'
            .'<input placeholder=" " class="input" id="reg-email" name="email" type="email" autocomplete="email" inputmode="email" required spellcheck="false" aria-describedby="reg-email-hint"></div>'
            .'<span class="field__hint" id="reg-email-hint">Doğrulama kodu bu adrese gelir.</span></div>',
            '<x-field label="E-posta" id="reg-email" name="email" type="email" autocomplete="email" inputmode="email" required spellcheck="false" hint="Doğrulama kodu bu adrese gelir." />',
        );
    }

    public function test_the_id_comes_from_the_name(): void
    {
        $html = $this->render('<x-field label="İl" name="shipping[city_id]" />');

        $this->assertStringContainsString('<label class="field__label" for="shipping-city_id" id="shipping-city_id-label">İl</label>', $html);
        $this->assertStringContainsString('<input placeholder=" " class="input" id="shipping-city_id" name="shipping[city_id]" type="text">', $html);
    }

    public function test_a_field_needs_a_name_or_an_id(): void
    {
        $this->assertRenderFails('<x-field label="Ad" />', InvalidArgumentException::class, '<x-field> needs a name or an id.');
    }

    public function test_an_optional_field_with_a_tip_reads_it_as_its_description(): void
    {
        $this->assertRendersAs(
            '<div class="field field--float"><div class="field__box"><label class="field__label" for="tckn" id="tckn-label">T.C. Kimlik Numarası <span class="field__optional">(isteğe bağlı)</span></label>'
            .'<input placeholder=" " class="input" id="tckn" name="billing[national_id]" type="text" inputmode="numeric" maxlength="11" pattern="[0-9]{11}" data-validate="national-id" aria-describedby="tckn-tip">'
            .'<details class="toggletip" data-dismissible data-toggletip><summary class="toggletip__trigger" aria-labelledby="tckn-tip-name tckn-label"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#help"/></svg><span class="visually-hidden" id="tckn-tip-name">Açıklama</span></summary>'
            .'<div class="toggletip__content" role="note" id="tckn-tip">e-Arşiv Fatura için. Boş bırakırsanız fatura 11111111111 ile kesilir.</div></details></div></div>',
            '<x-field label="T.C. Kimlik Numarası" id="tckn" name="billing[national_id]" inputmode="numeric" maxlength="11" pattern="[0-9]{11}" data-validate="national-id" optional tip="e-Arşiv Fatura için. Boş bırakırsanız fatura 11111111111 ile kesilir." />',
        );
    }

    public function test_the_error_comes_from_the_error_bag(): void
    {
        $this->withViewErrors(['email' => 'E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com']);

        $this->assertRendersAs(
            '<div class="field field--float"><div class="field__box"><label class="field__label" for="email" id="email-label">E-posta <span class="field__required" aria-hidden="true">*</span></label>'
            .'<input placeholder=" " class="input" id="email" name="email" type="email" autocomplete="email" inputmode="email" required spellcheck="false" aria-describedby="email-error" aria-invalid="true"></div>'
            .'<span class="field__message field__message--error" id="email-error"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#alert"/></svg>E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com</span></div>',
            '<x-field label="E-posta" name="email" type="email" autocomplete="email" inputmode="email" required spellcheck="false" />',
        );
    }

    public function test_an_array_name_reads_its_dotted_error(): void
    {
        $this->withViewErrors(['shipping.city_id' => 'İl seçin.']);

        $html = $this->render('<x-field label="İl" name="shipping[city_id]"><x-select name="shipping[city_id]" :options="[34 => \'İstanbul\']" placeholder="Seçin" required /></x-field>');

        $this->assertStringContainsString('<select class="select" id="shipping-city_id" name="shipping[city_id]" required aria-describedby="shipping-city_id-error" aria-invalid="true">', $html);
        $this->assertStringContainsString('<span class="field__message field__message--error" id="shipping-city_id-error">', $html);
    }

    public function test_a_given_error_wins_and_every_note_is_described_in_order(): void
    {
        $this->withViewErrors(['code' => 'Sunucudan gelen hata.']);

        $this->assertRendersAs(
            '<div class="field field--float"><div class="field__box"><label class="field__label" for="code" id="code-label">İndirim Kodu <span class="field__optional">(isteğe bağlı)</span></label>'
            .'<input placeholder=" " class="input" id="code" name="code" type="text" aria-describedby="code-hint code-error code-success code-suggestion code-counter" aria-invalid="true"></div>'
            .'<span class="field__hint" id="code-hint">Büyük harfle.</span>'
            .'<span class="field__message field__message--error" id="code-error"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#alert"/></svg>Kod geçersiz.</span>'
            .'<span class="field__message field__message--success" id="code-success" role="status"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#success"/></svg>İndirim kodu uygulandı.</span>'
            .'<span class="field__suggestion" id="code-suggestion">Bunu mu demek istediniz: KIS15</span>'
            .'<span class="field__counter" id="code-counter">5 / 20</span></div>',
            '<x-field label="İndirim Kodu" name="code" optional hint="Büyük harfle." error="Kod geçersiz." success="İndirim kodu uygulandı." suggestion="Bunu mu demek istediniz: KIS15" counter="5 / 20" />',
        );
    }

    public function test_a_suggestion_slot_keeps_its_button(): void
    {
        $html = $this->render(
            '<x-field label="E-posta" name="email" type="email" required><x-slot:suggestion>Bunu mu demek istediniz: <x-button variant="tertiary" size="sm" class="js-only" data-fill="email" data-value="elif.demir@gmail.com">elif.demir@gmail.com</x-button></x-slot:suggestion></x-field>'
        );

        $this->assertStringContainsString(
            '<span class="field__suggestion" id="email-suggestion">Bunu mu demek istediniz: <button class="button button--tertiary button--sm js-only" type="button" data-fill="email" data-value="elif.demir@gmail.com">elif.demir@gmail.com</button></span>',
            $html,
        );
        $this->assertStringContainsString('aria-describedby="email-suggestion"', $html);
    }

    public function test_the_old_value_returns_after_a_failed_request(): void
    {
        $this->withOldInput(['email' => 'elif.demir@', 'shipping' => ['city_id' => '34']]);

        $this->assertStringContainsString(
            'name="email" type="email" value="elif.demir@"',
            $this->render('<x-field label="E-posta" name="email" type="email" />'),
        );
        $this->assertStringContainsString(
            '<option value="34" selected>İstanbul</option>',
            $this->render('<x-select name="shipping[city_id]" :options="[6 => \'Ankara\', 34 => \'İstanbul\']" />'),
        );
    }

    public function test_livewire_bindings_go_to_the_input_and_the_class_to_the_field(): void
    {
        $this->assertRendersAs(
            '<div class="field field--float field--center"><div class="field__box"><label class="field__label" for="email" id="email-label">E-posta <span class="field__required" aria-hidden="true">*</span></label>'
            .'<input placeholder=" " class="input" id="email" name="email" type="email" required wire:model.blur="email"></div></div>',
            '<x-field label="E-posta" name="email" type="email" required wire:model.blur="email" class="field--center" />',
        );
    }

    public function test_a_card_field_has_no_name(): void
    {
        $this->assertRendersAs(
            '<div class="field field--float"><div class="field__box"><div class="input-group"><label class="field__label" for="cc-number" id="cc-number-label">Kart Numarası <span class="field__required" aria-hidden="true">*</span></label>'
            .'<input placeholder=" " class="input input--mono" id="cc-number" type="text" autocomplete="cc-number" inputmode="numeric" required maxlength="23" spellcheck="false" data-payment-field="number">'
            .'<span class="input-group__brand card-brand" aria-hidden="true">VISA</span></div></div></div>',
            '<x-field label="Kart Numarası" id="cc-number"><x-input-group brand="VISA"><x-input id="cc-number" :name="false" autocomplete="cc-number" inputmode="numeric" required mono maxlength="23" spellcheck="false" data-payment-field="number" /></x-input-group></x-field>',
        );
    }

    public function test_a_conditionally_required_control_gets_the_asterisk(): void
    {
        $html = $this->render('<x-field label="Vergi Dairesi" name="tax_office" data-required-if="billing_type=corporate" />');

        $this->assertStringContainsString('Vergi Dairesi <span class="field__required" aria-hidden="true">*</span>', $html);
        $this->assertStringContainsString('data-required-if="billing_type=corporate"', $html);
    }

    public function test_a_field_beside_a_text_addon_keeps_its_label_above(): void
    {
        $this->assertRendersAs(
            '<div class="field"><label class="field__label" for="custom-amount">Başka Tutar <span class="field__optional">(isteğe bağlı)</span></label>'
            .'<span class="field__hint" id="custom-amount-hint">500–5.000 TL</span>'
            .'<div class="input-group"><input class="input" id="custom-amount" name="custom_amount" type="text" inputmode="numeric" aria-describedby="custom-amount-hint"><span class="input-group__addon">TL</span></div></div>',
            '<x-field label="Başka Tutar" id="custom-amount" name="custom_amount" optional hint="500–5.000 TL"><x-input-group addon="TL"><x-input id="custom-amount" name="custom_amount" inputmode="numeric" /></x-input-group></x-field>',
        );
    }

    public function test_a_file_field_with_a_tip_puts_the_tip_beside_the_label(): void
    {
        $this->assertRendersAs(
            '<div class="field"><div class="field__head"><label class="field__label" for="tt-photo" id="tt-photo-label">Fotoğraf <span class="field__optional">(isteğe bağlı)</span></label>'
            .'<details class="toggletip" data-dismissible data-toggletip><summary class="toggletip__trigger" aria-labelledby="tt-photo-tip-name tt-photo-label"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#help"/></svg><span class="visually-hidden" id="tt-photo-tip-name">Açıklama</span></summary>'
            .'<div class="toggletip__content" role="note" id="tt-photo-tip">Fotoğraflı değerlendirme 50 puan kazandırır.</div></details></div>'
            .'<div class="file-input"><svg class="icon file-input__icon" aria-hidden="true"><use href="/assets/icons.svg#camera"/></svg><span class="file-input__text">Fotoğraf seçin</span>'
            .'<input class="file-input__control" id="tt-photo" name="photo" type="file" accept="image/*" multiple aria-describedby="tt-photo-tip"></div></div>',
            '<x-field label="Fotoğraf" id="tt-photo" name="photo" optional tip="Fotoğraflı değerlendirme 50 puan kazandırır."><x-file-input id="tt-photo" name="photo" /></x-field>',
        );
    }

    public function test_a_select_floats_without_a_placeholder_attribute(): void
    {
        $this->assertRendersAs(
            '<div class="field field--float"><div class="field__box"><label class="field__label" for="ship-city" id="ship-city-label">İl <span class="field__required" aria-hidden="true">*</span></label>'
            .'<select class="select" id="ship-city" name="shipping[city_id]" autocomplete="shipping address-level1" required data-address-city data-combobox><option value="" disabled>Seçin</option><option value="1" selected translate="no">Adana</option><option value="6" translate="no">Ankara</option></select></div></div>',
            '<x-field label="İl" id="ship-city" name="shipping[city_id]"><x-select id="ship-city" name="shipping[city_id]" :options="[[1, \'Adana\', [\'translate\' => \'no\']], [6, \'Ankara\', [\'translate\' => \'no\']]]" value="1" placeholder="Seçin" autocomplete="shipping address-level1" required data-address-city data-combobox /></x-field>',
        );
    }

    public function test_a_select_takes_a_list_or_pairs_and_selects_by_value_or_label(): void
    {
        $this->assertRendersAs(
            '<select class="select" id="sort" name="sort"><option value="Önerilen">Önerilen</option><option value="Yeni" selected>Yeni</option></select>',
            '<x-select name="sort" :options="[\'Önerilen\', \'Yeni\']" value="Yeni" />',
        );

        $this->assertRendersAs(
            '<select class="select" id="interval" name="interval" required><option value="" disabled selected>Seçin</option><option value="30">30 günde bir</option></select>',
            '<x-select name="interval" :options="[30 => \'30 günde bir\']" placeholder="Seçin" required />',
        );
    }

    public function test_a_line_textarea_with_its_counter(): void
    {
        $this->assertRendersAs(
            '<div class="field field--float"><div class="field__box"><label class="field__label" for="ship-address" id="ship-address-label">Açık Adres <span class="field__required" aria-hidden="true">*</span></label>'
            .'<textarea placeholder=" " class="textarea textarea--line" id="ship-address" name="shipping[address_line]" rows="1" maxlength="200" autocomplete="shipping street-address" required aria-describedby="ship-address-counter"></textarea></div>'
            .'<span class="field__counter" id="ship-address-counter">0 / 200</span></div>',
            '<x-field label="Açık Adres" id="ship-address" name="shipping[address_line]" counter="0 / 200"><x-textarea id="ship-address" name="shipping[address_line]" line maxlength="200" autocomplete="shipping street-address" required /></x-field>',
        );
    }

    public function test_input_sizes_and_date_types(): void
    {
        $this->assertRendersAs(
            '<input class="input input--mono input--5ch" id="cvc" type="text" inputmode="numeric" maxlength="4">',
            '<x-input id="cvc" :name="false" inputmode="numeric" mono width="5ch" maxlength="4" />',
        );

        $this->assertRendersAs(
            '<input class="input input--date" id="send_time" name="send_time" type="time">',
            '<x-input name="send_time" type="time" />',
        );
    }

    public function test_a_password_never_comes_back_from_old_input(): void
    {
        $this->withOldInput(['password' => 'gizli']);

        $this->assertStringNotContainsString('value=', $this->render('<x-input name="password" type="password" />'));
    }

    public function test_the_password_field_pattern(): void
    {
        $this->assertRendersAs(
            '<div class="field field--float"><div class="field__box"><div class="input-group"><label class="field__label" for="reg-password" id="reg-password-label">Şifre <span class="field__required" aria-hidden="true">*</span></label>'
            .'<input placeholder=" " class="input" id="reg-password" name="password" type="password" autocomplete="new-password" required aria-describedby="reg-password-hint">'
            .'<button class="icon-button icon-button--sm input-group__action js-only" type="button" aria-label="Şifreyi göster" data-password-toggle="reg-password"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#eye"/></svg></button></div></div>'
            .'<span class="field__hint" id="reg-password-hint">En az 8 karakter. Uzun bir cümle en güvenlisi.</span></div>',
            '<x-password-field id="reg-password" label="Şifre" autocomplete="new-password" hint="En az 8 karakter. Uzun bir cümle en güvenlisi." />',
        );
    }

    public function test_the_password_field_binds_livewire_to_the_input(): void
    {
        $this->withViewErrors(['current_password' => 'Şifre yanlış.']);

        $html = $this->render('<x-password-field id="cl-password" name="current_password" label="Şifre" autocomplete="current-password" wire:model="password" />');

        $this->assertStringContainsString('<input placeholder=" " class="input" id="cl-password" name="current_password" type="password" autocomplete="current-password" required wire:model="password" aria-describedby="cl-password-error" aria-invalid="true">', $html);
        $this->assertStringContainsString('<span class="field__message field__message--error" id="cl-password-error">', $html);
    }

    public function test_the_input_group_with_an_icon_and_an_action(): void
    {
        $this->assertRendersAs(
            '<div class="input-group"><svg class="icon input-group__icon" aria-hidden="true"><use href="/assets/icons.svg#search"/></svg><input class="input" id="q" name="q" type="search"><button class="button input-group__action input-group__action--text" type="submit">Ara</button></div>',
            '<x-input-group icon="search"><x-input name="q" type="search" /><x-slot:action><x-button type="submit" class="input-group__action input-group__action--text">Ara</x-button></x-slot:action></x-input-group>',
        );
    }

    public function test_the_output_has_no_whitespace_between_tags(): void
    {
        $html = $this->render('<x-field label="Ad" name="first_name" required hint="Kimlikteki gibi." tip="Faturada yazar." error="Adınızı yazın." />');

        $this->assertDoesNotMatchRegularExpression('/>\s+</', $html);
        $this->assertDoesNotMatchRegularExpression('/\s>/', $html);
    }
}
