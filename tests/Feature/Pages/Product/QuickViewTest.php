<?php

namespace Tests\Feature\Pages\Product;

use App\Models\ProductView;
use PHPUnit\Framework\Attributes\DataProvider;

class QuickViewTest extends ProductPageTestCase
{
    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['tr' => ['tr'], 'en' => ['en']];
    }

    #[DataProvider('locales')]
    public function test_the_quick_view_is_the_dialogs_fragment_at_the_products_address(string $locale): void
    {
        $product = $this->product('amber-ve-sedir');
        $name = $product->translate('name', $locale);

        $response = $this->get($this->productUrl('amber-ve-sedir', $locale, ['view' => 'quick']))->assertOk();

        $this->assertTitle($response, __('Hızlı Bakış: :name', ['name' => $name], $locale));
        $response->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('data-quick-view-content', false)
            ->assertSee('<h2 class="product-header__title" id="qv-product">'.e($name).'</h2>', false)
            ->assertSee('data-add-to-cart', false)
            ->assertSee('qv-size', false)
            ->assertSee(__('Tüm Ayrıntıları Gör', [], $locale))
            ->assertDontSee('data-buy-box', false)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_a_quick_look_is_not_a_visit(): void
    {
        $this->get($this->productUrl('amber-ve-sedir', 'tr', ['view' => 'quick']))->assertOk();

        $this->assertSame(0, ProductView::query()->count());
    }

    #[DataProvider('locales')]
    public function test_a_sold_out_product_offers_the_stock_alert(string $locale): void
    {
        $this->get($this->productUrl('sabun-cicegi', $locale, ['view' => 'quick']))
            ->assertOk()
            ->assertSee('data-quick-view-content', false)
            ->assertSee('data-stock-alert', false)
            ->assertDontSee('data-add-to-cart', false);
    }

    public function test_the_alert_link_of_a_product_on_sale_names_the_dialog_it_opens(): void
    {
        $this->get($this->productUrl('amber-ve-sedir', 'tr', ['view' => 'quick']))
            ->assertOk()
            ->assertSee('buy-box__notify" href="#stock-alert" data-stock-alert="amber-ve-sedir"', false)
            ->assertDontSee('#stok-bildirimi', false);
    }
}
