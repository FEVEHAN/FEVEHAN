<?php

namespace Tests\Feature\Pages\Catalog;

use App\Http\Controllers\Shop\SearchController;

/**
 * Search (pages_shop.py › search, search_results, search_empty): the
 * live panel and its index, the results with their tabs and order, the
 * spelling suggestion when nothing is found, and the recent searches.
 */
class SearchPageTest extends CatalogPageTestCase
{
    public function test_the_search_page_opens_the_live_panel(): void
    {
        $response = $this->withSession([SearchController::RECENT => ['lavanta']])->get(route('search'));

        $response->assertOk();
        $this->assertTitle($response, 'Ara')
            ->assertSee('<h1 class="title-lg">Ara</h1>', false)
            ->assertSee('Ürün, koku notası, yazı ya da yardım konusu arayın; sonuçlar siz yazdıkça gelir.')
            ->assertSee('data-search-live="'.route('search-index').'"', false)
            ->assertSee('Son Aramalar')
            ->assertSee('lavanta')
            ->assertSee('Sedir');
    }

    public function test_the_live_index_lists_products_categories_notes_and_help(): void
    {
        $response = $this->get(route('search-index'));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('version', 1)
            ->assertJsonStructure(['version', 'text', 'groups', 'items' => [['k', 't', 'u']], 'synonyms']);

        $items = collect($response->json('items'));

        $this->assertTrue($items->contains(fn (array $item): bool => $item['t'] === 'Amber ve Sedir' && $item['k'] === 'product' && isset($item['e'])));
        $this->assertTrue($items->contains(fn (array $item): bool => $item['t'] === 'Oda Kokusu' && $item['k'] === 'collection'));
        $this->assertTrue($items->contains(fn (array $item): bool => $item['t'] === 'Sedir' && $item['k'] === 'note'));
        $this->assertTrue($items->contains(fn (array $item): bool => $item['u'] === route('faq').'#faq-1'));
        $this->assertContains(['sedir', 'cedar', 'zeder', 'ceder', 'cèdre'], $response->json('synonyms'));
    }

    public function test_results_list_the_products_and_remember_the_query(): void
    {
        $response = $this->get(route('search', ['q' => 'Sedir']));

        $response->assertOk()->assertSessionHas(SearchController::RECENT, ['Sedir']);
        $this->assertTitle($response, '“Sedir” Araması')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('“Sedir” İçin Sonuçlar')
            ->assertSee('koku notası bulundu.')
            ->assertSee('aria-label="Sonuç türü"', false)
            ->assertSee('<option value="relevance" selected>En Uygun</option>', false)
            ->assertSee('>Amber ve Sedir</a></h2>', false)
            ->assertSee('Sedir’i Evde İki Biçimde Kullanın')
            ->assertSee('data-bundle', false)
            ->assertSee('Sedir Nasıl Kokar?')
            ->assertSee('Sedirle iyi gidenler:')
            ->assertSee('Sedir Notasını Keşfet')
            ->assertSee('aria-labelledby="s-benzerkokular"', false);
    }

    public function test_results_speak_english_and_match_the_other_languages_words(): void
    {
        $this->get($this->english(fn () => route('search', ['q' => 'cedar'])))
            ->assertOk()
            ->assertSee('Results for “cedar”')
            ->assertSee('>Amber and Cedar</a></h2>', false);
    }

    public function test_the_notes_tab_lists_the_matching_notes(): void
    {
        $this->get(route('search', ['q' => 'sedir', 'type' => 'notes']))
            ->assertOk()
            ->assertSee('koku notası</p>', false)
            ->assertSee('class="card card--link stack stack--sm"', false);
    }

    public function test_no_result_offers_the_closest_spelling_and_a_way_on(): void
    {
        $response = $this->get(route('search', ['q' => 'lavendr']));

        $response->assertOk();
        $this->assertTitle($response, 'Sonuç Yok')
            ->assertSee('“lavendr” İçin Sonuç Bulunamadı')
            ->assertSee('Sık arananlar:')
            ->assertSee('Bunu mu Demek İstediniz: “Lavanta”?')
            ->assertSee('Adını Bilmiyorsanız')
            ->assertSee('Kokuya Göre Keşfedin')
            ->assertSee('aria-labelledby="s-çoksatanlar"', false);
    }

    public function test_nonsense_still_leads_somewhere(): void
    {
        $this->get(route('search', ['q' => 'qqqqzzzz']))
            ->assertOk()
            ->assertDontSee('Bunu mu Demek İstediniz')
            ->assertSee('Koku Bulucuyu Başlat')
            ->assertSee('Çok Satanlar');
    }

    public function test_clearing_forgets_the_recent_searches(): void
    {
        $this->withSession([SearchController::RECENT => ['sedir']])
            ->post(route('search.clear'))
            ->assertStatus(303)
            ->assertRedirect(route('search'))
            ->assertSessionMissing(SearchController::RECENT);
    }
}
