<?php

namespace Tests\Feature\Pages\Product;

use App\Models\Address;
use App\Models\Product;
use App\Models\ProductView;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

class ProductStatesTest extends ProductPageTestCase
{
    /**
     * Each state of the product page, in both languages: the product's
     * slug, what only that state shows (Turkish keys, translated for
     * English) and what it must not show.
     *
     * @return array<string, array{0: string, 1: string, 2: list<string>, 3: list<string>}>
     */
    public static function states(): array
    {
        $states = [
            'on sale' => ['amber-ve-sedir', ['Sepete Ekle', 'Birlikte Alın', 'Katmanlayın', 'Etikete isim yazdırın.', 'Hediye paketi ekleyin.', 'Taksit Seçenekleri', 'Aynı Koku Ailesinden'], ['Gelince Haber Ver</button>', 'Kurumsal Koşullar']],
            'sold out' => ['sabun-cicegi', ['Tükendi', 'Gelince Haber Ver', 'Benzer Kokulara Göz At'], ['Ön Sipariş Ver', 'Birlikte Alın', 'Taksit Seçenekleri']],
            'pre-order' => ['kis-bahcesi', ['Ön Sipariş', 'Ön Sipariş Ver', 'Taksit Seçenekleri'], ['Birlikte Alın', 'Gelince Haber Ver<']],
            'upcoming' => ['ilk-kar', ['Satışa Çıkınca Haber Ver', 'Favorilerinize ekleyin; satışa çıkınca listenizde görünür.'], ['Sepete Ekle</button>', 'Taksit Seçenekleri']],
            'discontinued' => ['pembe-biber', ['Üretimi Durduruldu', 'Koku Bulucuyu Dene'], ['Taksit Seçenekleri', 'id="buy-form"']],
            'subscription' => ['amber-ve-sedir-dolum', ['Abone Ol', 'Dolum Uyumluluğu', 'Uyar'], ['Birlikte Alın']],
        ];

        $rows = [];

        foreach ($states as $name => [$slug, $sees, $missing]) {
            foreach (['tr', 'en'] as $locale) {
                $rows["{$name} ({$locale})"] = [$slug, $locale, $sees, $missing];
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $sees
     * @param  list<string>  $missing
     */
    #[DataProvider('states')]
    public function test_each_state_draws_its_own_buy_box(string $slug, string $locale, array $sees, array $missing): void
    {
        $product = $this->product($slug);

        $response = $this->get($this->productUrl($slug, $locale))->assertOk();

        $this->assertTitle($response, $product->translate('name', $locale));
        $response->assertSee('data-buy-box', false)
            ->assertSee('<h1 class="product-header__title">'.e($product->translate('name', $locale)).'</h1>', false)
            ->assertSee('id="details"', false)
            ->assertSee('id="guvenlik"', false)
            ->assertSee('aria-labelledby="reviews-title"', false)
            ->assertSee('aria-labelledby="qa-title"', false);

        foreach ($sees as $text) {
            $response->assertSee(str_ends_with($text, '>') ? $text : __($text, [], $locale), str_ends_with($text, '>') ? false : true);
        }

        foreach ($missing as $text) {
            $response->assertDontSee(str_ends_with($text, '>') || str_contains($text, '=') ? $text : __($text, [], $locale), ! (str_ends_with($text, '>') || str_contains($text, '=')));
        }
    }

    public function test_the_meta_description_is_the_designs_formula(): void
    {
        $this->get($this->productUrl('amber-ve-sedir'))
            ->assertSee('<meta name="description" content="Amber ve Sedir: Bergamot, amber, sedir. Kokulu Mum, 220 g.">', false);

        $this->get($this->productUrl('amber-ve-sedir', 'en'))
            ->assertSee('<meta name="description" content="Amber and Cedar: bergamot, amber, cedar. Scented candle, 220 g.">', false);
    }

    public function test_the_page_is_open_graph_product_with_its_price(): void
    {
        $this->get($this->productUrl('amber-ve-sedir'))
            ->assertSee('<meta property="og:type" content="product">', false)
            ->assertSee('<meta property="product:price:amount" content="1250.00">', false)
            ->assertSee('<meta property="product:price:currency" content="TRY">', false)
            ->assertSee('<meta property="product:availability" content="in stock">', false);
    }

    public function test_the_breadcrumb_leads_through_the_top_category(): void
    {
        $this->get($this->productUrl('amber-ve-sedir'))
            ->assertSee('page-header--compact', false)
            ->assertSeeInOrder(['Ana Sayfa', 'Mum', 'Amber ve Sedir']);
    }

    public function test_the_corporate_price_list_is_not_indexed(): void
    {
        $response = $this->get($this->productUrl('amber-ve-sedir', 'tr', ['view' => 'b2b']))->assertOk();

        $response->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('data-price-tiers="[[25,937.5],[50,885.42],[100,833.33]]"', false)
            ->assertSee('Kurumsal Hesap')
            ->assertSee('Adede Göre Kurumsal Fiyat')
            ->assertSee('25–49 Adet')
            ->assertSee('100 Adet ve Üzeri')
            ->assertSee('<p class="b2b-total" data-tier-total>25 × 937,50'."\u{00A0}".'TL = <strong>23.437,50'."\u{00A0}".'TL</strong> + KDV</p>', false)
            ->assertSee('Kurumsal Koşullar')
            ->assertSee('data-tier-unit', false)
            ->assertDontSee('Taksit Seçenekleri');
    }

    public function test_a_corporate_customer_sees_their_company(): void
    {
        $user = User::factory()->create();
        Address::factory()->corporate()->asDefault()->for($user)->create(['company' => 'Atölye Kahve Ltd. Şti.']);

        $this->actingAs($user)->get($this->productUrl('amber-ve-sedir', 'tr', ['view' => 'b2b']))
            ->assertOk()
            ->assertSee('Kurumsal Hesap: Atölye Kahve Ltd. Şti.');
    }

    public function test_a_waiting_product_has_no_corporate_price_list(): void
    {
        $this->get($this->productUrl('sabun-cicegi', 'tr', ['view' => 'b2b']))
            ->assertOk()
            ->assertDontSee('data-price-tiers', false)
            ->assertDontSee('<meta name="robots" content="noindex, follow">', false);
    }

    public function test_the_gift_set_has_its_own_page(): void
    {
        foreach (['tr', 'en'] as $locale) {
            $set = $this->product('kesif-seti');
            $response = $this->get($this->productUrl('kesif-seti', $locale))->assertOk();

            $this->assertTitle($response, $set->translate('name', $locale));
            $response->assertSee('product-header__summary', false)
                ->assertSee(__('Kutunun İçinde', [], $locale))
                ->assertSee(__('Setteki Kokuların Büyük Boyları', [], $locale))
                ->assertSee(__('Nasıl Kullanılır?', [], $locale))
                ->assertSee('<p class="status status--success buy-box__stock">'.e(__('Stokta', [], $locale)).'</p>', false)
                ->assertSee(__('Setten Sonra :amount İndirim', ['amount' => money(30000, false, $locale)], $locale))
                ->assertSee('s-settekikokularınbüyükboy', false);
        }
    }

    public function test_a_hidden_product_is_not_found(): void
    {
        $product = $this->product('amber-ve-sedir');
        $product->forceFill(['published_at' => now()->addDay()])->save();

        $this->get($this->productUrl('amber-ve-sedir'))->assertNotFound();
    }

    public function test_each_visit_is_remembered_for_recently_viewed(): void
    {
        $this->keepSession($this->get($this->productUrl('kuru-gul'))->assertOk());
        $this->get($this->productUrl('kuru-gul'))->assertOk();

        $this->assertSame(1, ProductView::query()->where('product_id', $this->product('kuru-gul')->getKey())->count());

        $response = $this->get($this->productUrl('amber-ve-sedir'))
            ->assertOk()
            ->assertSee(__('Son Baktıklarınız'))
            ->assertSee('s-sonbaktıklarınız', false);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));
    }

    public function test_a_members_views_are_kept_on_their_account(): void
    {
        $user = $this->elif();

        $this->actingAs($user)->get($this->productUrl('kuru-gul'))->assertOk();

        $this->assertTrue(ProductView::query()->whereBelongsTo($user)->where('product_id', $this->product('kuru-gul')->getKey())->exists());
    }

    public function test_reviews_are_paged_and_filtered(): void
    {
        $product = $this->product('amber-ve-sedir');
        $count = $product->reviews()->where('status', 'published')->count();

        $response = $this->get($this->productUrl('amber-ve-sedir', 'tr', ['rating' => 5]))->assertOk();
        $response->assertSee('aria-current="true"', false);

        if ($count > 10) {
            $this->get($this->productUrl('amber-ve-sedir'))->assertSee('yorum-sayfasi=2#reviews-title', false);
        } else {
            $this->get($this->productUrl('amber-ve-sedir'))->assertDontSee('yorum-sayfasi=2', false);
        }
    }

    public function test_a_favourite_shows_its_pressed_heart(): void
    {
        $user = $this->elif();
        $this->assertInstanceOf(Product::class, $this->product('amber-ve-sedir'));

        $this->actingAs($user)->get($this->productUrl('amber-ve-sedir'))
            ->assertOk()
            ->assertSee('aria-pressed="true" formaction', false);
    }
}
