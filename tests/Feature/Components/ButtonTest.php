<?php

namespace Tests\Feature\Components;

use InvalidArgumentException;

class ButtonTest extends ComponentTestCase
{
    public function test_an_icon_is_decorative_unless_it_has_a_label(): void
    {
        $this->assertRendersAs(
            '<svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#truck"/></svg>',
            '<x-icon name="truck" />',
        );

        $this->assertRendersAs(
            '<svg class="icon icon--sm" role="img" aria-label="Doğrulanmış alıcı"><use href="/assets/icons.svg#verified"/></svg>',
            '<x-icon name="verified" size="sm" label="Doğrulanmış alıcı" />',
        );

        $this->assertRendersAs(
            '<svg class="icon input-group__icon" aria-hidden="true"><use href="/assets/icons.svg#search"/></svg>',
            '<x-icon name="search" class="input-group__icon" />',
        );
    }

    public function test_an_icon_missing_from_the_sprite_stops_the_page(): void
    {
        $this->assertRenderFails('<x-icon name="no-such-icon" />', InvalidArgumentException::class, 'Icon [no-such-icon] is not in public/assets/icons.svg.');
    }

    public function test_a_button_writes_its_type_and_variant(): void
    {
        $this->assertRendersAs('<button class="button" type="button">Vazgeç</button>', '<x-button>Vazgeç</x-button>');

        $this->assertRendersAs(
            '<button class="button button--primary button--block" type="submit"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#lock"/></svg>Siparişi Onayla ve Öde</button>',
            '<x-button variant="primary" type="submit" icon-start="lock" block>Siparişi Onayla ve Öde</x-button>',
        );

        $this->assertRendersAs(
            '<button class="button button--sm" type="button">Tekrar Dene</button>',
            '<x-button size="sm">Tekrar Dene</x-button>',
        );
    }

    public function test_a_button_that_changes_the_page_is_a_link(): void
    {
        $this->assertRendersAs(
            '<a class="button button--tertiary link" href="/mum/">Tümünü Gör<svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#arrow-right"/></svg></a>',
            '<x-button variant="tertiary" href="/mum/" icon-end="arrow-right" class="link">Tümünü Gör</x-button>',
        );
    }

    public function test_the_caller_attributes_follow_the_component_own_and_stay_bare(): void
    {
        $this->assertRendersAs(
            '<button class="button button--inverse button--sm" type="button" data-sw-update>Yenile</button>',
            '<x-button variant="inverse" size="sm" data-sw-update>Yenile</x-button>',
        );

        $this->assertRendersAs(
            '<button class="button" type="button" command="close" commandfor="sg-dialog" wire:click="close">Vazgeç</button>',
            '<x-button command="close" commandfor="sg-dialog" wire:click="close">Vazgeç</x-button>',
        );
    }

    public function test_a_busy_button_keeps_its_label_as_its_name(): void
    {
        $this->assertRendersAs(
            '<button class="button button--primary" type="submit" aria-busy="true"><span>Kaydet</span></button>',
            '<x-button variant="primary" type="submit" busy>Kaydet</x-button>',
        );
    }

    public function test_a_disabled_button_and_a_disabled_link(): void
    {
        $this->assertRendersAs('<button class="button" type="button" disabled>Gönder</button>', '<x-button disabled>Gönder</x-button>');

        $this->assertRendersAs(
            '<a class="button" role="link" aria-disabled="true">Sonraki</a>',
            '<x-button href="/sayfa/2" disabled>Sonraki</x-button>',
        );
    }

    public function test_a_phone_number_never_breaks(): void
    {
        $this->assertRendersAs(
            "<a class=\"button\" href=\"tel:+908500000000\">0850\u{00A0}000\u{00A0}00\u{00A0}00</a>",
            '<x-button href="tel:+908500000000">0850 000 00 00</x-button>',
        );
    }

    public function test_an_icon_button_is_named_by_its_label(): void
    {
        $this->assertRendersAs(
            '<button class="icon-button" type="button" aria-label="Kapat" command="close" commandfor="sg-dialog"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#close"/></svg></button>',
            '<x-icon-button icon="close" label="Kapat" command="close" commandfor="sg-dialog" />',
        );

        $this->assertRendersAs(
            '<a class="icon-button" href="/sepet" aria-label="Sepet, 3 ürün"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#bag"/></svg><span class="badge badge--count icon-button__badge" aria-hidden="true">3</span></a>',
            '<x-icon-button icon="bag" label="Sepet, 3 ürün" href="/sepet" :badge="3" />',
        );
    }

    public function test_an_icon_button_toggles_waits_and_disables(): void
    {
        $this->assertRendersAs(
            '<button class="icon-button icon-button--outline" type="submit" aria-label="Amber ve Sedir favorilere ekle" aria-pressed="false" data-wishlist><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#heart"/></svg></button>',
            '<x-icon-button icon="heart" label="Amber ve Sedir favorilere ekle" variant="outline" :pressed="false" type="submit" data-wishlist />',
        );

        $this->assertRendersAs(
            '<button class="icon-button icon-button--sm" type="button" aria-label="Yenile" aria-busy="true" disabled><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#refresh"/></svg></button>',
            '<x-icon-button icon="refresh" label="Yenile" size="sm" busy disabled />',
        );

        $this->assertRendersAs(
            '<a class="icon-button" role="link" aria-disabled="true" aria-label="Sonraki"><svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#chevron-right"/></svg></a>',
            '<x-icon-button icon="chevron-right" label="Sonraki" href="/2" disabled />',
        );
    }

    public function test_a_button_group(): void
    {
        $this->assertRendersAs(
            '<div class="button-group button-group--stretch"><button class="button" type="button">Temizle</button><button class="button button--primary" type="button">48 Ürünü Göster</button></div>',
            '<x-button-group stretch><x-button>Temizle</x-button><x-button variant="primary">48 Ürünü Göster</x-button></x-button-group>',
        );
    }
}
