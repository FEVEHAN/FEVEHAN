<?php

namespace Tests\Feature\Components;

class PhoneInputTest extends ComponentTestCase
{
    /**
     * The country list as ui.phone_input writes it: the often used first
     * (data-often), then the rest, the chosen one selected.
     */
    private function countryOptions(string $selected = 'TR'): string
    {
        $options = '';

        foreach ([config('shop.phone_countries'), config('shop.phone_countries_more')] as $group => $countries) {
            foreach ($countries as $code => $dial) {
                $options .= '<option value="'.$code.'" data-dial="'.ltrim($dial, '+').'"'
                    .($group === 0 ? ' data-often' : '').($code === $selected ? ' selected' : '')
                    .' translate="no">'.$code.' '.$dial.'</option>';
            }
        }

        return $options;
    }

    public function test_the_countries_come_from_the_config(): void
    {
        config([
            'shop.phone_countries' => ['TR' => '+90', 'DE' => '+49'],
            'shop.phone_countries_more' => ['AT' => '+43'],
        ]);

        $this->assertRendersAs(
            '<div class="input-group phone-input"><select class="select phone-input__country" name="phone_country" aria-label="Ülke kodu" autocomplete="tel-country-code">'
            .'<option value="TR" data-dial="90" data-often selected translate="no">TR +90</option>'
            .'<option value="DE" data-dial="49" data-often translate="no">DE +49</option>'
            .'<option value="AT" data-dial="43" translate="no">AT +43</option></select>'
            .'<input class="input" id="phone" name="phone" type="text" inputmode="tel" autocomplete="tel-national" value="" data-phone></div>',
            '<x-phone-input />',
        );
    }

    public function test_the_phone_in_its_field_carries_the_label_inside_the_group(): void
    {
        $this->assertRendersAs(
            '<div class="field field--float"><div class="field__box"><div class="input-group phone-input"><select class="select phone-input__country" name="shipping[phone_country]" aria-label="Ülke kodu" autocomplete="tel-country-code">'
            .$this->countryOptions('DE').'</select>'
            .'<label class="field__label" for="ship-phone" id="ship-phone-label">Cep Telefonu <span class="field__required" aria-hidden="true">*</span></label>'
            .'<input placeholder=" " class="input" id="ship-phone" name="shipping[phone]" type="text" inputmode="tel" autocomplete="tel-national" value="1512 3456789" required data-phone aria-describedby="ship-phone-hint"></div></div>'
            .'<span class="field__hint" id="ship-phone-hint">Kargo firması teslimat için arar.</span></div>',
            '<x-field label="Cep Telefonu" id="ship-phone" name="shipping[phone]" hint="Kargo firması teslimat için arar."><x-phone-input id="ship-phone" name="shipping[phone]" value="1512 3456789" country="de" required /></x-field>',
        );
    }

    public function test_the_field_marks_the_number_invalid(): void
    {
        $this->withViewErrors(['phone' => 'Telefon numarasını kontrol edin.']);

        $html = $this->render('<x-field label="Cep Telefonu" name="phone"><x-phone-input required /></x-field>');

        $this->assertStringContainsString('value="" required data-phone aria-describedby="phone-error" aria-invalid="true">', $html);
        $this->assertStringContainsString('<span class="field__message field__message--error" id="phone-error">', $html);
    }

    public function test_on_its_own_the_error_marks_the_number(): void
    {
        $this->assertStringContainsString(
            '<input class="input" id="phone" name="phone" type="text" inputmode="tel" autocomplete="tel-national" value="" required aria-invalid="true" aria-describedby="phone-error" data-phone>',
            $this->render('<x-phone-input required error="Telefon numarasını kontrol edin." />'),
        );
    }

    public function test_livewire_and_conditions_go_to_the_number_the_class_to_the_group(): void
    {
        $html = $this->render('<x-phone-input id="dl-phone" name="recipient_phone" class="mt-2" data-required-if="delivery=email" wire:model.blur="phone" wire:key="phone" />');

        $this->assertStringStartsWith('<div class="input-group phone-input mt-2" wire:key="phone"><select class="select phone-input__country" name="recipient_phone_country"', $html);
        $this->assertStringContainsString('value="" data-required-if="delivery=email" wire:model.blur="phone" data-phone></div>', $html);
    }

    public function test_the_sent_number_and_country_return_after_a_failed_request(): void
    {
        $session = $this->app['session.store'];
        $session->put('_old_input', ['phone' => '532 000 00 00', 'phone_country' => 'NL']);
        request()->setLaravelSession($session);

        $html = $this->render('<x-phone-input />');

        $this->assertStringContainsString('<option value="NL" data-dial="31" data-often selected translate="no">NL +31</option>', $html);
        $this->assertStringContainsString('<option value="TR" data-dial="90" data-often translate="no">TR +90</option>', $html);
        $this->assertStringContainsString('value="532 000 00 00"', $html);
    }
}
