<?php

namespace Tests\Feature\Components;

class SpecialInputTest extends ComponentTestCase
{
    public function test_a_date_field_shows_its_format_so_its_label_is_always_up(): void
    {
        $this->assertRendersAs(
            '<div class="field field--float"><div class="field__box"><label class="field__label" for="send_date" id="send_date-label">Gönderim Tarihi <span class="field__optional">(isteğe bağlı)</span></label>'
            .'<input class="input input--date" id="send_date" name="send_date" type="date" min="2026-12-18" wire:model.blur="sendDate" aria-describedby="send_date-tip">'
            .'<details class="toggletip" data-dismissible data-toggletip><summary class="toggletip__trigger" aria-labelledby="send_date-tip-name send_date-label"><svg class="icon icon--sm" aria-hidden="true"><use href="/assets/icons.svg#help"/></svg><span class="visually-hidden" id="send_date-tip-name">Açıklama</span></summary>'
            .'<div class="toggletip__content" role="note" id="send_date-tip">Boş bırakırsanız ödeme onaylanınca gönderilir.</div></details></div></div>',
            '<x-field label="Gönderim Tarihi" name="send_date" optional tip="Boş bırakırsanız ödeme onaylanınca gönderilir."><x-date-input name="send_date" min="2026-12-18" wire:model.blur="sendDate" /></x-field>',
        );
    }

    public function test_a_date_input_on_its_own_describes_itself(): void
    {
        $this->withViewErrors(['birthday' => 'Geçerli bir tarih girin.']);

        $this->assertRendersAs(
            '<input class="input input--date" id="birthday" name="birthday" type="date" value="1990-05-01" max="2026-12-18" autocomplete="bday" required aria-describedby="birthday-hint birthday-error" aria-invalid="true">',
            '<x-date-input name="birthday" value="1990-05-01" max="2026-12-18" autocomplete="bday" required hint />',
        );
    }

    public function test_the_price_range_sends_only_its_two_numbers(): void
    {
        $thumb = fn (string $end, int $value, string $label): string => '<input class="range__thumb" type="range" min="0" max="3000" step="50" value="'.$value.'" aria-label="'.$label.'" data-range-'.$end.'>';
        $number = fn (string $id, string $name, int $value, string $label): string => '<div class="range__field"><label class="range__label" for="'.$id.'">'.$label.'</label>'
            .'<div class="input-group"><input class="input" id="'.$id.'" name="'.$name.'" type="number" inputmode="numeric" min="0" max="3000" step="1" value="'.$value.'"><span class="input-group__addon">TL</span></div></div>';

        $this->assertRendersAs(
            '<fieldset class="range" data-range><legend class="visually-hidden">Fiyat Aralığı</legend>'
            .'<div class="range__slider" data-range-slider hidden><div class="range__track"><div class="range__fill"></div></div>'
            .$thumb('from', 250, 'En düşük fiyat').$thumb('to', 1500, 'En yüksek fiyat').'</div>'
            .'<div class="range__fields">'.$number('desktop-price-min', 'price[min]', 250, 'En Az')
            .'<span class="range__separator" aria-hidden="true">–</span>'
            .$number('desktop-price-max', 'price[max]', 1500, 'En Çok').'</div></fieldset>',
            '<x-price-range prefix="desktop" :low="250" :high="1500" />',
        );
    }

    public function test_a_disabled_price_range_binds_livewire_to_each_end(): void
    {
        $html = $this->render('<x-price-range prefix="drawer" :low="0" :high="3000" disabled wire:model.live.debounce.400ms="price" />');

        $this->assertStringStartsWith('<fieldset class="range" data-range disabled>', $html);
        $this->assertStringContainsString('value="0" disabled wire:model.live.debounce.400ms="price.min">', $html);
        $this->assertStringContainsString('value="3000" disabled wire:model.live.debounce.400ms="price.max">', $html);
        $this->assertStringContainsString('data-range-to disabled>', $html);
    }

    public function test_the_code_input_in_its_centred_field(): void
    {
        $this->assertRendersAs(
            '<div class="field field--center"><label class="field__label" for="otp">Doğrulama Kodu <span class="field__required" aria-hidden="true">*</span></label>'
            .'<input class="input code-input" id="otp" name="code" type="text" value="" autocomplete="one-time-code" inputmode="numeric" required maxlength="6" pattern="[0-9]{6}" wire:model="code"></div>',
            '<x-field label="Doğrulama Kodu" id="otp" name="code" class="field--center"><x-code-input id="otp" wire:model="code" /></x-field>',
        );

        $this->assertStringContainsString('maxlength="4" pattern="[0-9]{4}"', $this->render('<x-code-input :length="4" />'));
    }

    public function test_the_password_strength_line(): void
    {
        $this->assertRendersAs(
            '<div class="password-strength js-only" data-password-strength="reg-password" hidden><span class="password-strength__bar" aria-hidden="true"><i></i><i></i><i></i></span>'
            .'<span class="password-strength__text" aria-live="polite" data-password-strength-text></span></div>',
            '<x-password-strength for="reg-password" />',
        );
    }

    public function test_the_file_input_in_its_field(): void
    {
        $this->assertRendersAs(
            '<div class="field"><label class="field__label" for="kv-file">Ek Belge <span class="field__optional">(isteğe bağlı)</span></label>'
            .'<span class="field__hint" id="kv-file-hint">PDF ya da fotoğraf, en çok 10 MB.</span>'
            .'<div class="file-input"><svg class="icon file-input__icon" aria-hidden="true"><use href="/assets/icons.svg#upload"/></svg><span class="file-input__text">Belge seçin</span>'
            .'<input class="file-input__control" id="kv-file" name="attachments[]" type="file" accept="image/*,application/pdf" multiple aria-describedby="kv-file-hint"></div></div>',
            '<x-field label="Ek Belge" id="kv-file" name="attachments[]" optional hint="PDF ya da fotoğraf, en çok 10 MB."><x-file-input id="kv-file" name="attachments[]" accept="image/*,application/pdf" text="Belge seçin" hint /></x-field>',
        );
    }

    public function test_the_file_input_binds_livewire_to_the_control(): void
    {
        $this->assertRendersAs(
            '<div class="file-input" data-dragging-zone><svg class="icon file-input__icon" aria-hidden="true"><use href="/assets/icons.svg#camera"/></svg><span class="file-input__text">Fotoğraf seçin</span>'
            .'<input class="file-input__control" id="photo" name="photo" type="file" accept="image/*" wire:model="photo"></div>',
            '<x-file-input name="photo" :multiple="false" wire:model="photo" data-dragging-zone />',
        );
    }

    public function test_the_file_list_states(): void
    {
        $remove = fn (string $name): string => '<button class="icon-button icon-button--sm file-list__remove" type="button" aria-label="'.$name.' dosyasını kaldır"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#close"/></svg></button>';
        $icon = '<svg class="icon file-list__icon" aria-hidden="true"><use href="/assets/icons.svg#image"/></svg>';

        $this->assertRendersAs(
            '<ul class="file-list" role="list">'
            .'<li class="file-list__item">'.$icon.'<span class="file-list__body"><span class="file-list__name">mum-1.jpg</span><span class="file-list__meta">1,2 MB</span></span>'.$remove('mum-1.jpg').'</li>'
            .'<li class="file-list__item file-list__item--uploading">'.$icon.'<span class="file-list__body"><span class="file-list__name">mum-2.jpg</span><span class="file-list__meta">Yükleniyor, %45</span>'
            .'<progress class="progress__bar file-list__progress" max="100" value="45" aria-label="mum-2.jpg yükleniyor">%45</progress></span>'.$remove('mum-2.jpg').'</li>'
            .'<li class="file-list__item file-list__item--error">'.$icon.'<span class="file-list__body"><span class="file-list__name">video.mov</span><span class="file-list__meta">48 MB</span>'
            .'<span class="field__message field__message--error"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#alert"/></svg>Dosya 10 MB’tan büyük.</span></span>'.$remove('video.mov').'</li></ul>',
            '<x-file-list :files="$files" />',
            ['files' => [
                ['name' => 'mum-1.jpg', 'meta' => '1,2 MB'],
                (object) ['name' => 'mum-2.jpg', 'meta' => 45, 'state' => 'uploading'],
                ['name' => 'video.mov', 'meta' => '48 MB', 'state' => 'error', 'error' => 'Dosya 10 MB’tan büyük.'],
            ]],
        );
    }

    public function test_the_file_list_in_english(): void
    {
        $this->useEnglish();

        $html = $this->render('<x-file-list :files="[[\'name\' => \'a.jpg\', \'meta\' => 45, \'state\' => \'uploading\']]" />');

        $this->assertStringContainsString('<span class="file-list__meta">Uploading, 45%</span>', $html);
        $this->assertStringContainsString('aria-label="Uploading a.jpg">45%</progress>', $html);
        $this->assertStringContainsString('aria-label="Remove a.jpg"', $html);
    }

    public function test_the_error_summary_lists_what_no_field_can_show(): void
    {
        $this->assertRendersAs(
            '<div class="error-summary" role="alert" tabindex="-1" aria-labelledby="error-summary-title" autofocus><h2 class="error-summary__title" id="error-summary-title"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#alert"/></svg>Siparişiniz Tamamlanmadı</h2>'
            .'<ul class="error-summary__list" role="list"><li><a href="/sepet">Amber ve Sedir (220 g) tükendi. Sepetten çıkarın ya da başka boyut seçin.</a></li>'
            .'<li><a href="/odeme#co-shipping">Seçtiğiniz kargo firması bu adrese teslimat yapmıyor. Başka bir kargo seçin.</a></li><li>Ödeme sağlayıcısına ulaşılamadı.</li></ul></div>',
            '<x-error-summary title="Siparişiniz Tamamlanmadı" :errors="$errors" />',
            ['errors' => [
                ['text' => 'Amber ve Sedir (220 g) tükendi. Sepetten çıkarın ya da başka boyut seçin.', 'href' => '/sepet'],
                ['Seçtiğiniz kargo firması bu adrese teslimat yapmıyor. Başka bir kargo seçin.', '/odeme#co-shipping'],
                'Ödeme sağlayıcısına ulaşılamadı.',
            ]],
        );
    }

    public function test_the_error_summary_draws_nothing_without_errors_and_ignores_field_errors(): void
    {
        $this->withViewErrors(['email' => 'E-posta adresinizi kontrol edin.']);

        $this->assertSame('', $this->render('<x-error-summary title="Siparişiniz Tamamlanmadı" />'));
        $this->assertSame('', $this->render('<x-error-summary title="Siparişiniz Tamamlanmadı" :errors="[]" />'));
    }

    public function test_the_error_summary_heading_and_id(): void
    {
        $html = $this->render('<x-error-summary id="es" heading="h3" title="Ödeme Alınamadı" :errors="[\'Kart reddedildi.\']" />');

        $this->assertStringContainsString('aria-labelledby="es-title" autofocus><h3 class="error-summary__title" id="es-title">', $html);
    }
}
