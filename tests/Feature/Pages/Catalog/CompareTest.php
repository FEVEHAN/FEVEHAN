<?php

namespace Tests\Feature\Pages\Catalog;

use App\Domain\Product\Comparison;
use App\Enums\ProductType;
use App\Models\Product;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Product comparison: the list in the session (four at most), the page with
 * its table and its empty state, remove and clear, the button on a product
 * page.
 */
class CompareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
    }

    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    /** @return Collection<int, Product> */
    private function candles(int $count)
    {
        return Product::query()->visible()->where('type', '!=', ProductType::GiftCard)->orderBy('id')->limit($count)->get();
    }

    #[Test]
    public function an_empty_list_says_how_to_add_a_product(): void
    {
        $this->get('/karsilastir/')
            ->assertOk()
            ->assertSee('Karşılaştıracak Ürün Yok')
            ->assertSee('<meta name="robots" content="noindex, follow">', false);
    }

    #[Test]
    public function products_are_added_from_their_page_and_shown_side_by_side(): void
    {
        [$first, $second] = $this->candles(2)->all();

        $this->get($first->url)->assertSee('action="'.route('compare.store').'"', false)->assertSee('Karşılaştır');

        $this->post(route('compare.store'), ['product' => $first->slug])->assertRedirect(route('compare'));
        $this->post(route('compare.store'), ['product' => $second->slug])->assertRedirect(route('compare'));

        $page = $this->get('/karsilastir/')->assertOk()->assertSee('2 ürün, en çok 4.');
        $page->assertSee($first->name)->assertSee($second->name)->assertSee('Boyut Seçenekleri')->assertSee('Koku');
        $this->assertSame([$first->getKey(), $second->getKey()], session('compare'));
    }

    #[Test]
    public function a_fifth_product_is_refused_and_one_can_be_removed_or_the_list_cleared(): void
    {
        $products = $this->candles(5);
        $this->assertCount(5, $products);

        foreach ($products->take(4) as $product) {
            $this->post(route('compare.store'), ['product' => $product->slug]);
        }

        $this->post(route('compare.store'), ['product' => $products[4]->slug])->assertSessionHas('warning');
        $this->assertCount(Comparison::MAX, session('compare'));

        $this->post(route('compare.store'), ['remove' => $products[0]->slug])->assertSessionHas('status');
        $this->assertCount(3, session('compare'));

        $this->post(route('compare.store'), ['product' => $products[4]->slug]);
        $this->assertContains($products[4]->getKey(), session('compare'));

        $this->post(route('compare.store'), ['clear' => 1]);
        $this->assertSame([], session('compare', []));
    }

    #[Test]
    public function a_product_taken_off_sale_leaves_the_list_and_a_gift_card_is_not_compared(): void
    {
        [$first, $second] = $this->candles(2)->all();
        $this->post(route('compare.store'), ['product' => $first->slug]);
        $this->post(route('compare.store'), ['product' => $second->slug]);

        $second->forceFill(['published_at' => null])->save();
        $this->get('/karsilastir/')->assertOk()->assertSee('1 ürün, en çok 4.');
        $this->assertSame([$first->getKey()], session('compare'));

        $card = Product::query()->where('type', ProductType::GiftCard)->first();

        if ($card instanceof Product) {
            $this->post(route('compare.store'), ['product' => $card->slug])->assertSessionHas('warning');
            $this->assertSame([$first->getKey()], session('compare'));
        }
    }
}
