<?php

namespace Tests\Feature\CatalogComponents;

use Illuminate\Support\Fluent;
use Illuminate\Support\HtmlString;
use Tests\Feature\CatalogComponents\Concerns\BuildsCatalogFixtures;
use Tests\TestCase;

class MerchandisingTest extends TestCase
{
    use BuildsCatalogFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    private function collection(array $overrides = []): Fluent
    {
        return new Fluent(array_merge([
            'name' => 'Kokulu Mumlar',
            'url' => 'https://shop.test/kokulu-mumlar',
            'products_count' => 1284,
            'shape' => 'jar',
            'tone' => 'amber',
        ], $overrides));
    }

    public function test_a_collection_card_reads_its_name_and_count(): void
    {
        $html = (string) $this->blade('<x-collection-card :collection="$collection" />', ['collection' => $this->collection()]);

        $this->assertStringStartsWith('<a class="collection-card" href="https://shop.test/kokulu-mumlar"><span class="media media--3x2"', $html);
        $this->assertStringContainsString(
            '<div class="collection-card__body"><div class="collection-card__label"><h3 class="collection-card__title">Kokulu Mumlar</h3><span class="collection-card__meta">1.284 ürün</span></div><span class="collection-card__arrow"><svg',
            $html,
        );

        $this->blade('<x-collection-card :collection="$collection" heading="span" meta="Hediye Rehberi" />', ['collection' => $this->collection()])
            ->assertSee('<span class="collection-card__title">Kokulu Mumlar</span><span class="collection-card__meta">Hediye Rehberi</span>', false);
    }

    public function test_the_collection_grid_lists_the_cards(): void
    {
        $collections = [$this->collection(), $this->collection(['name' => 'Oda Kokuları']), $this->collection(['name' => 'Tütsüler'])];

        $html = $this->squish((string) $this->blade('<x-collection-grid :collections="$collections" heading="h2" />', ['collections' => $collections]));

        $this->assertStringStartsWith('<ul class="collection-grid" role="list"><li><a class="collection-card"', $html);
        $this->assertSame(3, substr_count($html, '<h2 class="collection-card__title">'));
    }

    public function test_a_family_tile_has_its_swatch_notes_and_count(): void
    {
        $family = new Fluent(['key' => 'woody', 'name' => 'Odunsu', 'notes' => ['Sedir', 'sandal ağacı', 'amber'], 'products_count' => 24]);

        $this->assertSame(
            '<a class="family-tile swatch--woody" href="https://shop.test/kokulu-mumlar?family[]=woody"><span class="family-tile__swatch" aria-hidden="true"></span>'
            .'<span class="family-tile__name">Odunsu</span><span class="family-tile__notes">Sedir, sandal ağacı, amber</span><span class="family-tile__count">24 ürün</span></a>',
            (string) $this->blade('<x-family-tile :family="$family" href="https://shop.test/kokulu-mumlar?family[]=woody" />', ['family' => $family]),
        );
    }

    public function test_the_spotlight_sells_one_product_up_close(): void
    {
        $product = $this->product(['notes' => [['top', 'Bergamot'], ['base', 'Amber, sedir']]]);

        $html = $this->squish((string) $this->blade('<x-spotlight :product="$product" eyebrow="Ayın Kokusu" />', ['product' => $product]));

        $this->assertStringStartsWith('<article class="spotlight"><div class="spotlight__media">', $html);
        $this->assertStringContainsString('<p class="spotlight__eyebrow">Ayın Kokusu</p><h3 class="title-md spotlight__title"><a href="https://shop.test/amber-ve-sedir-kokulu-mum">Amber ve Sedir Kokulu Mum</a></h3><p class="text-sm text-secondary">Kokulu Mum · 220 g</p>', $html);
        $this->assertStringContainsString('<dl class="scent-notes">', $html);
        $this->assertStringContainsString('<form action="'.route('cart.add').'" method="post" data-add-to-cart>', $html);
        $this->assertStringContainsString('Ürüne Git', $html);

        $soldOut = (string) $this->blade('<x-spotlight :product="$product" eyebrow="Ayın Kokusu" />', ['product' => $this->product(['is_sold_out' => true])]);

        $this->assertStringNotContainsString('data-add-to-cart', $soldOut);
        $this->assertStringContainsString('<a class="button button--primary button--block" href="https://shop.test/amber-ve-sedir-kokulu-mum#stok-bildirimi"', $soldOut);
    }

    public function test_a_hero_with_many_slides_is_a_carousel(): void
    {
        $slides = [
            ['eyebrow' => 'Yılbaşı', 'title' => 'Kışın Kokuları', 'lead' => 'Sıcak notalar, uzun akşamlar.', 'actions' => [['label' => 'Alışverişe Başla', 'href' => '/kokulu-mumlar/']], 'shape' => 'jar', 'tone' => 'amber', 'video' => ['webm' => '/media/kis.webm', 'mp4' => '/media/kis.mp4'], 'poster' => '/media/kis.jpg'],
            ['title' => 'Hediye Rehberi', 'actions' => new HtmlString('<a class="button" href="/hediye-rehberi/">İncele</a>'), 'shape' => 'box', 'tone' => 'stone', 'focus' => 'end'],
        ];

        $html = $this->squish((string) $this->blade('<x-hero-slider :slides="$slides" />', ['slides' => $slides]));

        $this->assertStringStartsWith('<section class="hero-slider hero-slider--full" aria-roledescription="karusel" aria-label="Öne Çıkanlar" data-slider><div class="hero-slider__track" id="hero-track" aria-live="off">', $html);
        $this->assertStringContainsString('<div class="hero-slider__slide" role="group" aria-roledescription="slayt" aria-label="1 / 2" data-slider-slide>', $html);
        $this->assertStringContainsString('<video class="hero-slider__video" data-src="/media/kis.webm" poster="/media/kis.jpg" muted loop playsinline preload="none" aria-hidden="true" tabindex="-1" data-slider-video></video>', $html);
        $this->assertStringContainsString('<p class="hero-slider__eyebrow">Yılbaşı</p><h1 class="hero-slider__title" id="hero-title-1">Kışın Kokuları</h1><p class="hero-slider__lead">Sıcak notalar, uzun akşamlar.</p>', $html);
        $this->assertStringContainsString('<div class="hero-slider__actions"><a class="button button--primary" href="/kokulu-mumlar/">Alışverişe Başla</a></div>', $html);
        $this->assertStringContainsString('<div class="hero-slider__media hero-slider__media--focus-end">', $html);
        $this->assertStringContainsString('<h2 class="hero-slider__title" id="hero-title-2">Hediye Rehberi</h2><div class="hero-slider__actions"><a class="button" href="/hediye-rehberi/">İncele</a></div>', $html);
        $this->assertStringContainsString('<button class="hero-slider__dot" type="button" data-slider-to="0" aria-controls="hero-track" aria-current="true" aria-label="Slayt 1: Kışın Kokuları">', $html);
        $this->assertStringContainsString('<span class="hero-slider__count" aria-hidden="true" data-slider-counter>1 / 2</span>', $html);
        $this->assertStringContainsString('data-slider-play', $html);
    }

    public function test_a_single_slide_is_a_plain_hero(): void
    {
        $html = $this->squish((string) $this->blade('<x-hero-slider :slides="$slides" />', ['slides' => [['title' => 'Kışın Kokuları', 'video' => '/media/kis.mp4']]]));

        $this->assertStringStartsWith('<section class="hero-slider hero-slider--full hero-slider--single" aria-labelledby="hero-title-1"><div class="hero-slider__track" id="hero-track"><div class="hero-slider__slide" data-slider-slide>', $html);
        $this->assertStringNotContainsString('<video', $html);
        $this->assertStringNotContainsString('hero-slider__controls', $html);
    }
}
