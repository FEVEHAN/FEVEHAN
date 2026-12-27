<?php

namespace Tests\Feature\Pages\Catalog;

use App\Domain\Catalog\CategoryListing;
use App\Domain\Catalog\UseFacets;
use App\Enums\ProductType;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;

/**
 * A category page (pages_shop.py › collection; decisions 0126, 0131,
 * 0132): the list, its filters and order, "Daha Fazla Göster", the empty
 * filter result, the questions and the guide, and what the root
 * namespace answers for categories.
 */
class CollectionPageTest extends CatalogPageTestCase
{
    public function test_a_category_lists_its_products_with_filters_in_turkish(): void
    {
        $category = $this->category('oda-kokusu');
        $total = Product::query()->visible()->inCategory($category)->count();

        $response = $this->get('/oda-kokusu/');

        $response->assertOk();
        $this->assertTitle($response, 'Oda Kokusu')
            ->assertSee('<link rel="canonical" href="'.shop_url('/oda-kokusu/').'">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="'.shop_url('/en/room-fragrance/').'">', false)
            ->assertDontSee('<meta name="robots"', false)
            ->assertSee('<h1 class="title-lg">Oda Kokusu</h1>', false)
            ->assertSee('<nav aria-label="Kokuya göre"><ul class="chip-list chip-list--scroll" role="list">', false)
            ->assertSee('<a class="chip" href="'.route('collection', $category).'" aria-current="page">Tümü <span class="chip__count">'.$total.'</span></a>', false)
            ->assertSee('<aside class="facet-aside" aria-label="Filtreler"><form id="filter-form" action="'.route('collection', $category).'" data-submit-on-change>', false)
            ->assertSee('name="in_stock"', false)
            ->assertSee('name="family[]" value="woody"', false)
            ->assertSee('name="type[]" value="room_spray"', false)
            ->assertSee('name="price[max]"', false)
            ->assertSee('<p class="toolbar__count" role="status">'.$total.' ürün</p>', false)
            ->assertSee('class="product-grid product-grid--3"', false)
            ->assertSee($total.' üründen '.min($total, CategoryListing::PER_PAGE).' tanesini görüntülüyorsunuz.')
            ->assertSee('aria-labelledby="cg-faq"', false)
            ->assertSee('<details class="accordion__item" name="cg-faq">', false)
            ->assertSee('Hangi Koku Size Göre?')
            ->assertSee('Oda Kokusu Rehberi')
            ->assertSee('class="drawer drawer--start" id="filters"', false)
            ->assertSee('id="filter-form-mobile" action="'.route('collection', $category).'" data-facet-count="'.route('collection.facets', ['category' => $category->getKey()]).'"', false)
            ->assertSee($total.' Ürünü Göster');
    }

    public function test_a_category_describes_itself_for_search_engines(): void
    {
        $this->get('/oda-kokusu/')
            ->assertOk()
            ->assertSee('"@type": "BreadcrumbList"', false)
            ->assertSee('"@type": "CollectionPage"', false)
            ->assertSee('"url": "'.shop_url('/oda-kokusu/').'"', false)
            ->assertSee('"@type": "ItemList"', false)
            ->assertSee('"url": "'.shop_url('/amber-oda-kokusu/').'"', false)
            ->assertSee('"@type": "FAQPage"', false)
            ->assertSee('"name": "Oda kokusu ne kadar süre kalıcıdır?"', false);
    }

    public function test_a_category_speaks_english(): void
    {
        $response = $this->get('/en/room-fragrance/');

        $response->assertOk();
        $this->assertTitle($response, 'Room Fragrance')
            ->assertSee('<html lang="en"', false)
            ->assertSee('<link rel="canonical" href="'.shop_url('/en/room-fragrance/').'">', false)
            ->assertSee('<link rel="alternate" hreflang="tr" href="'.shop_url('/oda-kokusu/').'">', false)
            ->assertSee('Scent Family')
            ->assertSee('Room Fragrance Guide');
    }

    public function test_filters_narrow_the_list_and_keep_the_canonical_address(): void
    {
        $category = $this->category('oda-kokusu');
        $woody = Product::query()->visible()->inCategory($category)->whereHas('scentFamily', fn ($query) => $query->where('key', 'woody'))->count();

        $response = $this->followingRedirects()->get('/oda-kokusu/?family%5B%5D=woody');

        $response->assertOk()
            ->assertSee('<link rel="canonical" href="'.shop_url('/oda-kokusu/').'">', false)
            ->assertSee('<p class="toolbar__count" role="status">'.$woody.' ürün</p>', false)
            ->assertSee('<ul class="applied-filters" role="list" aria-label="Uygulanan filtreler">', false)
            ->assertSee('aria-label="Odunsu filtresini kaldır"', false)
            ->assertSee('name="family[]" value="woody" checked', false)
            ->assertSee('<span class="facet__selected">1 Seçili</span>', false)
            ->assertSee('>Amber Oda Kokusu</a></h2>', false)
            ->assertDontSee('>Mango Oda Kokusu</a></h2>', false);
    }

    public function test_the_order_and_the_stock_filter_apply(): void
    {
        $category = $this->category('oda-kokusu');
        $available = Product::query()->visible()->inCategory($category)->with('variants')->get()
            ->filter(fn (Product $product): bool => CategoryListing::inStock($product))
            ->sortBy(fn (Product $product): int => (int) $product->price)
            ->values();
        $titles = $available->take(3)->map(fn (Product $product): string => '>'.e($product->name).'</a></h2>')->all();

        $this->followingRedirects()->get('/oda-kokusu/?sort=price_asc&in_stock=1')
            ->assertOk()
            ->assertSee('<option value="price_asc" selected>', false)
            ->assertSee('name="in_stock" value="1" checked', false)
            ->assertSee('<p class="toolbar__count" role="status">'.$available->count().' ürün</p>', false)
            ->assertSeeInOrder($titles, false);
    }

    public function test_room_burn_time_and_occasion_filters_come_from_the_products(): void
    {
        $category = $this->category('mum');
        $products = Product::query()->visible()->inCategory($category)->with('variants')->get();
        $gifts = $products->filter(fn (Product $product): bool => in_array('valentines', (array) $product->occasions, true));
        $this->assertNotEmpty($gifts);

        $this->followingRedirects()->get($category->url.'?occasion%5B%5D=valentines&occasion%5B%5D=nope')
            ->assertOk()
            ->assertSee('Hediye ve Özel Gün')
            ->assertSee('name="occasion[]" value="valentines" checked', false)
            ->assertSee('aria-label="Sevgililer Günü filtresini kaldır"', false)
            ->assertSee('<p class="toolbar__count" role="status">'.$gifts->count().' ürün</p>', false);

        $large = $products->filter(fn (Product $product): bool => $product->variants->contains('size_code', 'large'));
        $listing = new CategoryListing($category, Request::create('/', 'GET', ['room' => ['large'], 'burn' => ['long']]));

        $this->assertSame($large->count(), $listing->count());
        $this->assertSame(route('collection', $category).'buyuk-oda/uzun-yanma/', $listing->address());
        $this->assertContains('short', $listing->items()[0]['burn']);
    }

    public function test_a_diffuser_fits_the_rooms_its_bottle_can_fill(): void
    {
        foreach (['50 ml' => ['small'], '100 ml' => ['small', 'medium'], '200 ml' => ['medium']] as $size => $rooms) {
            $product = Product::factory()->ofType(ProductType::ReedDiffuser)->withDefaultVariant()->create();
            $product->variants()->update(['name' => json_encode(['tr' => $size, 'en' => $size])]);

            $this->assertSame($rooms, UseFacets::of($product->fresh('variants'))['room'], $size);
        }
    }

    public function test_more_products_are_added_page_by_page(): void
    {
        $category = $this->category('oda-kokusu');

        /* More products than one page holds. */
        Product::factory()->count(CategoryListing::PER_PAGE)->ofType(ProductType::RoomSpray)->withDefaultVariant()->create(['category_id' => $category->getKey()]);

        $total = Product::query()->visible()->inCategory($category)->count();

        $this->get('/oda-kokusu/')
            ->assertOk()
            ->assertSee($total.' üründen '.CategoryListing::PER_PAGE.' tanesini görüntülüyorsunuz.')
            ->assertSee('href="'.route('collection', $category).'sayfa-2/"', false);

        $this->followingRedirects()->get('/oda-kokusu/?page=2')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.shop_url('/oda-kokusu/sayfa-2/').'">', false)
            ->assertSee($total.' üründen '.min($total, 2 * CategoryListing::PER_PAGE).' tanesini görüntülüyorsunuz.');

        $this->get('/oda-kokusu/sayfa-9/')->assertNotFound();
    }

    public function test_a_filtered_or_sorted_list_is_not_indexed_but_the_plain_one_and_its_pages_are(): void
    {
        $robots = '<meta name="robots" content="noindex, follow">';

        $this->get('/oda-kokusu/')->assertOk()->assertDontSee($robots, false);
        $this->followingRedirects()->get('/oda-kokusu/?type%5B%5D=reed_diffuser')->assertOk()->assertSee($robots, false);
        $this->followingRedirects()->get('/oda-kokusu/?sort=price_asc')->assertOk()->assertSee($robots, false)
            ->assertSee('<link rel="canonical" href="'.shop_url('/oda-kokusu/').'">', false);
        $this->followingRedirects()->get('/oda-kokusu/?sort=featured')->assertOk()->assertDontSee($robots, false);
    }

    public function test_a_filter_that_finds_nothing_says_why_and_offers_a_way_on(): void
    {
        $category = $this->category('oda-kokusu');
        $total = Product::query()->visible()->inCategory($category)->count();

        $response = $this->followingRedirects()->get('/oda-kokusu/?price%5Bmin%5D=0&price%5Bmax%5D=100');

        $response->assertOk();
        $this->assertTitle($response, 'Oda Kokusu (Sonuç Yok)')
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertDontSee('<link rel="canonical"', false)
            ->assertSee('"@type": "BreadcrumbList"', false)
            ->assertDontSee('"@type": "CollectionPage"', false)
            ->assertSee('<p class="toolbar__count" role="status">0 ürün</p>', false)
            ->assertSee('aria-label="0–100'."\u{00A0}".'TL filtresini kaldır"', false)
            ->assertSee('Tümünü Temizle')
            ->assertSee('Filtreyi Biraz Gevşetelim')
            ->assertSee('Seçtiğiniz fiyat aralığında oda kokusu yok; en uygun fiyatlısı 552,00'."\u{00A0}".'TL.', false)
            ->assertSee($total.' Ürünün Tümünü Gör')
            ->assertSee('aria-labelledby="ce-near"', false)
            ->assertSee('Mum Aksesuarları')
            ->assertSee('Uzun Kibrit bütçenize uyar.')
            ->assertSee('Hediye Kartı')
            ->assertSee('aria-labelledby="ce-picks"', false)
            ->assertSee('0 Ürünü Göster')
            ->assertSee('type="submit" disabled form="filter-form-mobile"', false)
            ->assertDontSee('aria-labelledby="cg-faq"', false)
            ->assertDontSee('aria-labelledby="cg-guide"', false);
    }

    public function test_the_drawer_counts_come_from_every_products_facet_values(): void
    {
        $category = $this->category('oda-kokusu');

        $response = $this->getJson(route('collection.facets', ['category' => $category->getKey()]));

        $response->assertOk()
            ->assertJsonStructure(['items' => [['type', 'price', 'in_stock']]])
            ->assertJsonFragment(['type' => 'room_spray', 'family' => 'woody', 'price' => 690, 'in_stock' => true]);

        $this->assertCount(Product::query()->visible()->inCategory($category)->count(), $response->json('items'));
        $this->getJson(route('collection.facets', ['category' => 999]))->assertNotFound();
    }

    public function test_a_subcategory_lives_under_its_parent(): void
    {
        $parent = $this->category('mum');
        Category::factory()->childOf($parent)->create([
            'name' => ['tr' => 'Kokulu Mum', 'en' => 'Scented Candle'],
            'slug' => ['tr' => 'soya-mumlari', 'en' => 'scented-candles'],
        ]);

        $response = $this->get('/mum/soya-mumlari/');

        $response->assertOk();
        $response->assertSee('<title>Kokulu Mum', false)
            ->assertSee('<li class="breadcrumb__item"><a href="'.route('collection', $parent).'">Mum</a></li>', false);

        $this->get('/en/candles/scented-candles/')->assertOk();
        $this->get('/soya-mumlari/')->assertOk()->assertSee('<link rel="canonical" href="'.shop_url('/mum/soya-mumlari/').'">', false);
        $this->get('/oda-kokusu/soya-mumlari/')->assertNotFound();
    }

    public function test_an_old_slug_moves_to_the_new_address_of_the_category(): void
    {
        $category = $this->category('tutsu');
        $category->setTranslation('slug', 'tr', 'tutsuler')->save();

        $this->get('/tutsu/')->assertStatus(301)->assertRedirect('/tutsuler/');
        $this->get('/tutsuler/')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.shop_url('/tutsuler/').'">', false);
    }

    public function test_unknown_or_hidden_addresses_are_not_found(): void
    {
        $this->get('/boyle-bir-sayfa-yok/')->assertNotFound();

        Category::query()->whereSlug('tutsu', 'tr')->update(['is_active' => false]);

        $this->get('/tutsu/')->assertNotFound();
        $this->get('/amber-ve-sedir-kokusu/ikinci/')->assertNotFound();
    }
}
