<?php

namespace Tests\Feature\CatalogComponents;

use Tests\Feature\CatalogComponents\Concerns\BuildsCatalogFixtures;
use Tests\TestCase;

class FacetsAndSearchTest extends TestCase
{
    use BuildsCatalogFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    /** @return list<array<string, mixed>> */
    private function facets(): array
    {
        return [
            ['type' => 'switch', 'name' => 'in_stock', 'checked' => true],
            ['type' => 'choice', 'title' => 'Tür', 'name' => 'type[]', 'open' => true, 'options' => [
                ['value' => 'candle', 'label' => 'Kokulu Mum', 'count' => 12],
                ['value' => 'diffuser', 'label' => 'Oda Kokusu', 'count' => 0],
            ], 'selected' => ['candle']],
            ['type' => 'choice', 'title' => 'Koku Ailesi', 'name' => 'family[]', 'options' => [['value' => 'woody', 'label' => 'Odunsu', 'count' => 6]]],
            ['type' => 'price', 'low' => 500, 'high' => 1500, 'floor' => 0, 'ceiling' => 3000, 'step' => 50],
        ];
    }

    public function test_facets_render_the_switch_choices_and_price(): void
    {
        $html = $this->squish((string) $this->blade('<x-facets prefix="d" :facets="$facets" />', ['facets' => $this->facets()]));

        $this->assertStringStartsWith('<div class="facets"><div class="facet"><div class="facet__content"><label class="switch">', $html);
        $this->assertStringContainsString('<span>Yalnızca stoktakiler</span></span><input class="switch__input" type="checkbox" role="switch" name="in_stock" value="1" checked></label>', $html);
        $this->assertStringContainsString('<details class="facet" open><summary class="facet__summary">Tür<span class="facet__selected">1 Seçili</span></summary>', $html);
        $this->assertStringContainsString('<label class="choice"><input class="choice__input" type="checkbox" name="type[]" value="candle" checked><span class="choice__text">Kokulu Mum</span><span class="choice__count">12</span></label>', $html);
        $this->assertStringContainsString('<label class="choice" data-empty><input class="choice__input" type="checkbox" name="type[]" value="diffuser"><span class="choice__text">Oda Kokusu</span><span class="choice__count">0</span></label>', $html);
        $this->assertStringContainsString('<details class="facet"><summary class="facet__summary">Koku Ailesi</summary>', $html);
        $this->assertStringContainsString("<details class=\"facet\" open><summary class=\"facet__summary\">Fiyat<span class=\"facet__selected\">500–1.500\u{a0}TL</span></summary>", $html);
        $this->assertStringContainsString('name="price[min]"', $html);
        $this->assertStringContainsString('name="price[max]"', $html);
    }

    public function test_a_livewire_facet_binds_its_inputs(): void
    {
        $facets = [['type' => 'choice', 'title' => 'Koku Ailesi', 'name' => 'family[]', 'model' => 'families', 'options' => [['value' => 'woody', 'label' => 'Odunsu']]]];

        $html = (string) $this->blade('<x-facets prefix="m" :facets="$facets" />', ['facets' => $facets]);

        $this->assertStringContainsString('<details class="facet" wire:ignore.self>', $html);
        $this->assertStringContainsString('value="woody" wire:model.live="families"><span class="choice__text">Odunsu</span></label>', $html);
    }

    public function test_the_toolbar_counts_and_sorts_with_the_filter_form(): void
    {
        $html = $this->squish((string) $this->blade('<x-facets.toolbar :count="1284" sort="price_asc" />'));

        $this->assertStringStartsWith('<div class="toolbar toolbar--sticky"><p class="toolbar__count" role="status">1.284 ürün</p><div class="toolbar__actions">', $html);
        $this->assertStringContainsString('command="show-modal"', $html);
        $this->assertStringContainsString('commandfor="filters"', $html);
        $this->assertStringContainsString('Filtrele', $html);
        $this->assertStringContainsString('<label class="visually-hidden" for="sort">Sırala</label>', $html);
        $this->assertStringContainsString('form="filter-form"', $html);
        $this->assertMatchesRegularExpression('/<option value="price_asc"[^>]*selected/', $html);

        $plain = (string) $this->blade('<x-facets.toolbar :count="3" :drawer="false" :sticky="false" />');

        $this->assertStringStartsWith('<div class="toolbar">', $plain);
        $this->assertStringNotContainsString('facet-trigger', $plain);
    }

    public function test_the_search_panel_marks_the_matches_server_side(): void
    {
        $groups = [
            ['kind' => 'product', 'label' => 'Ürünler', 'count' => 2, 'items' => [
                ['k' => 'product', 't' => 'Amber ve Sedir Kokulu Mum', 'm' => 'Kokulu Mum · 220 g', 'e' => '1.250,00 TL', 'u' => '/amber-ve-sedir-kokulu-mum/', 'v' => 'jar amber'],
                ['k' => 'product', 't' => 'Kış Akşamı Kokulu Mum', 'm' => 'Kokulu Mum', 'e' => '990,00 TL', 'u' => '/kis-aksami/', 'n' => 'Tarçın, sedir, vanilya', 'v' => 'jar wax'],
            ]],
            ['kind' => 'note', 'label' => 'Notalar', 'items' => [['k' => 'note', 't' => 'Sedir', 'm' => 'Odunsu', 'u' => '/notalar/sedir/']]],
        ];

        $html = $this->squish((string) $this->blade(
            '<x-search-panel value="sed" script="/build/search.js" :groups="$groups" :recent="[\'Amber\']" :trends="[\'Sandal Ağacı\']" />',
            ['groups' => $groups],
        ));

        $this->assertStringStartsWith('<div class="search-page" data-search-live="'.route('search-index').'" data-search-script="/build/search.js">', $html);
        $this->assertStringContainsString('<form class="search-form" action="'.route('search').'" role="search">', $html);
        $this->assertStringContainsString('name="q" type="search" value="sed"', $html);
        $this->assertStringContainsString('aria-describedby="search-hint"><button', $html);
        $this->assertStringContainsString('<p class="search-page__summary" data-search-summary>“sed” için 3 sonuç</p>', $html);
        $this->assertStringContainsString('<h2 class="search-group__title" id="sl-product">Ürünler <span class="search-group__count">2</span></h2>', $html);
        $this->assertStringContainsString('<span class="search-option__title">Amber ve <mark>Sed</mark>ir Kokulu Mum</span>', $html);
        $this->assertStringContainsString('<span class="search-option__why">Notalarında: Tarçın, <mark>sed</mark>ir, vanilya</span>', $html);
        $this->assertStringContainsString('<span class="search-option__end">1.250,00 TL</span>', $html);
        $this->assertStringContainsString('<h2 class="search-group__title" id="sl-note">Notalar <span class="search-group__count">1</span></h2>', $html);
        $this->assertStringContainsString('<span class="search-option__title"><mark>Sed</mark>ir</span>', $html);
        $this->assertStringContainsString('data-search-all', $html);
        $this->assertStringContainsString('“sed” İçin 3 Sonucun Tümünü Gör', $html);
        $this->assertStringContainsString('<a class="chip" href="'.e(route('search', ['q' => 'amber'])).'">', $html);
        $this->assertStringContainsString('<a class="search-trends__item" href="'.e(route('search', ['q' => 'sandal ağacı'])).'">Sandal Ağacı</a>', $html);
        $this->assertStringContainsString('<form action="'.route('search.clear').'" method="post" data-search-clear>', $html);
        $this->assertStringContainsString('<a class="search-option" href="'.route('order-tracking').'">', $html);
        $this->assertStringContainsString('<a class="link-arrow" href="'.route('scent-finder').'">Koku Bulucuyu Dene', $html);
    }

    public function test_the_empty_field_keeps_the_best_sellers_ready(): void
    {
        $html = (string) $this->blade('<x-search-panel value="" script="/build/search.js" :idle="$idle" :trends="[]" />', ['idle' => [$this->product()]]);

        $this->assertStringContainsString('<p class="search-page__summary" data-search-summary hidden></p>', $html, 'the live script finds its containers');
        $this->assertStringContainsString('data-search-groups', $html);
        $this->assertStringContainsString('<template data-search-idle><section class="search-group" aria-labelledby="sl-trending"><h2 class="search-group__title" id="sl-trending">Çok Satanlar <span class="search-group__count">1</span></h2>', $html);
        $this->assertStringContainsString('<span class="search-option__title">Amber ve Sedir Kokulu Mum</span><span class="search-option__meta">Kokulu Mum · 220 g</span>', $html);
        $this->assertStringNotContainsString('sa-trends', $html);
    }

    public function test_livewire_results_replace_the_server_groups(): void
    {
        $this->blade('<x-search-panel value="sed" script="/build/search.js" wire:model.live.debounce.300ms="query"><p>Livewire sonuçları</p></x-search-panel>')
            ->assertSee('<p>Livewire sonuçları</p>', false)
            ->assertSee('aria-describedby="search-hint" wire:model.live.debounce.300ms="query">', false)
            ->assertDontSee('data-search-summary', false);
    }
}
