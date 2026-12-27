<?php

namespace Tests\Feature\Pages\Product;

use PHPUnit\Framework\Attributes\DataProvider;

class GiftCardPageTest extends ProductPageTestCase
{
    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['tr' => ['tr'], 'en' => ['en']];
    }

    #[DataProvider('locales')]
    public function test_the_gift_card_is_a_form_for_amount_recipient_note_and_day(string $locale): void
    {
        $response = $this->get($this->productUrl('hediye-karti', $locale))->assertOk();

        $this->assertTitle($response, __('Dijital Hediye Kartı', [], $locale));
        $response->assertSee(__('Hediye Kartı', [], $locale))
            ->assertSee('id="gc-form"', false)
            ->assertSee('data-gift-card ', false)
            ->assertSee('data-gift-card-min="'.intdiv((int) config('shop.gift_card.min'), 100).'"', false)
            ->assertSee('data-gift-card-max="'.intdiv((int) config('shop.gift_card.max'), 100).'"', false)
            ->assertSee('name="amount"', false)
            ->assertSee('id="gc-amount"', false)
            ->assertSee('name="delivery"', false)
            ->assertSee('id="gc-name"', false)
            ->assertSee('id="gc-email"', false)
            ->assertSee('id="gc-note"', false)
            ->assertSee('id="gc-date"', false)
            ->assertSee('data-gc-price', false)
            ->assertSee('action="'.($locale === 'tr' ? route('cart.add') : route('en.cart.add')).'"', false)
            ->assertDontSee('data-buy-box', false);
    }

    #[DataProvider('locales')]
    public function test_the_gift_card_has_its_offer_and_questions_structured(string $locale): void
    {
        $graphs = $this->jsonLd($this->get($this->productUrl('hediye-karti', $locale))->assertOk());
        $types = array_column($graphs, '@type');

        $this->assertContains('Product', $types);
        $this->assertContains('FAQPage', $types);
        $this->assertContains('BreadcrumbList', $types);

        $faq = $graphs[array_search('FAQPage', $types, true)];
        $this->assertCount(6, $faq['mainEntity']);
        $this->assertSame('Question', $faq['mainEntity'][0]['@type']);
        $this->assertStringNotContainsString('<', $faq['mainEntity'][0]['acceptedAnswer']['text']);

        $product = $graphs[array_search('Product', $types, true)];
        $this->assertSame('AggregateOffer', $product['offers']['@type']);
        $this->assertSame(5, $product['offers']['offerCount']);
    }
}
