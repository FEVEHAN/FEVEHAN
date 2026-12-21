<?php

namespace Tests\Feature\Pages\Services;

use App\Domain\Content\BoxSet;
use App\Livewire\BoxBuilder;
use App\Models\Setting;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;

/**
 * Build your own set (box-builder): the page, the live summary
 * (App\Livewire\BoxBuilder) and the products it offers (App\Domain\Content\BoxSet).
 */
class BoxBuilderPageTest extends ServicesPageTestCase
{
    #[Test]
    public function the_page_answers_in_both_languages(): void
    {
        $response = $this->get('/kendi-setinizi-olusturun/')->assertOk();

        $this->assertTitle($response, 'Kendi Setinizi Oluşturun')
            ->assertSee('Üç ürün seçin: %15 indirimli, tek hediye kutusunda ve not kartıyla gelsin.')
            ->assertSee('action="'.route('box-builder.store').'"', false)
            ->assertSee('id="box-form"', false)
            ->assertSee('data-add-to-cart', false)
            ->assertSee('form="box-form"', false)
            ->assertSee('1. Üç Ürün Seçin')
            ->assertSee('Setinizdeki ürünler')
            ->assertSee('3 ürün seçin, %15 indirim açılsın.')
            ->assertSee('Setten beğenmediğiniz ürünü 14 gün içinde iade edebilirsiniz.');

        $this->assertTitle($this->get('/en/build-your-set/')->assertOk(), 'Build Your Own Set')
            ->assertSee('1. Choose Three Products')
            ->assertSee('Add Set to Cart');
    }

    #[Test]
    public function it_offers_the_products_of_the_groups_with_kind_size_and_price(): void
    {
        $response = $this->get('/kendi-setinizi-olusturun/')->assertOk();

        foreach (['Kokulu Mum', 'Difüzör ve Sprey', 'Tütsü'] as $group) {
            $response->assertSee('<h2 class="title-sm">'.$group.'</h2>', false);
        }

        $response->assertSee('name="items[]" value="amber-ve-sedir"', false)
            ->assertSee('name="items[]" value="beyaz-ada-cayi"', false)
            ->assertSee('name="items[]" value="paculi"', false)
            ->assertSee('Amber ve Sedir')
            ->assertSee(money(app(BoxSet::class)->products()->get('amber-ve-sedir')->price));
    }

    #[Test]
    public function a_refused_submission_brings_the_picks_back(): void
    {
        $this->withSession(['_old_input' => ['items' => ['amber-ve-sedir', 'beyaz-ada-cayi'], 'box_type' => 'wooden']])
            ->get('/kendi-setinizi-olusturun/')
            ->assertOk()
            ->assertSee('value="amber-ve-sedir" checked', false)
            ->assertSee('Bir ürün daha seçin, %15 indirim açılsın.')
            ->assertSee('3 üründen 2 tanesi seçildi')
            ->assertSee('<span class="box-slot__name">Beyaz Ada Çayı</span>', false)
            ->assertSee('<span class="box-slot__name">3. Ürün</span>', false);
    }

    #[Test]
    public function the_summary_follows_the_picks(): void
    {
        Livewire::test(BoxBuilder::class)
            ->assertSee('3 üründen 0 tanesi seçildi')
            ->set('items', ['amber-ve-sedir'])
            ->assertSee('2 ürün daha seçin, %15 indirim açılsın.')
            ->set('items', ['amber-ve-sedir', 'kuru-gul'])
            ->assertSee('Bir ürün daha seçin, %15 indirim açılsın.')
            ->set('items', ['amber-ve-sedir', 'kuru-gul', 'paculi'])
            ->assertSee('Setiniz hazır: %15 indirim sepette uygulanır.')
            ->assertSee('3 üründen 3 tanesi seçildi');
    }

    #[Test]
    public function a_pick_past_the_size_is_refused_and_unknown_slugs_are_dropped(): void
    {
        Livewire::test(BoxBuilder::class)
            ->set('items', ['amber-ve-sedir', 'kuru-gul', 'paculi', 'yesil-cay'])
            ->assertSet('items', ['amber-ve-sedir', 'kuru-gul', 'paculi'])
            ->assertSee('Setiniz dolu; başka bir ürün seçmek için önce birini çıkarın.')
            ->set('items', ['amber-ve-sedir', 'hediye-karti', 'amber-ve-sedir'])
            ->assertSet('items', ['amber-ve-sedir']);
    }

    #[Test]
    public function the_wooden_box_shows_its_price(): void
    {
        Livewire::test(BoxBuilder::class)
            ->assertSee('Kraft Hediye Kutusu')
            ->set('boxType', 'wooden')
            ->assertSeeHtml('<dt>Hediye Kutusu</dt><dd>'.e(money(config('shop.gift_wrap.box_price'))))
            ->set('boxType', 'gold')
            ->assertSet('boxType', 'kraft');
    }

    #[Test]
    public function the_panel_can_change_the_groups(): void
    {
        Setting::put('box_builder', ['groups' => [
            ['title' => ['tr' => 'Kış Seçkisi', 'en' => 'Winter Picks'], 'products' => ['siyah-tutun', 'paculi', 'ilk-kar', 'yok-boyle-bir-urun']],
        ]]);

        $groups = app(BoxSet::class)->groups();

        $this->assertCount(1, $groups);
        $this->assertSame('Kış Seçkisi', $groups[0]['title']);
        /* An upcoming product (not on sale yet) and an unknown slug are left out. */
        $this->assertSame(['siyah-tutun', 'paculi'], $groups[0]['products']->map(fn ($product) => $product->translate('slug', 'tr'))->all());

        $this->get('/kendi-setinizi-olusturun/')
            ->assertOk()
            ->assertSee('<h2 class="title-sm">Kış Seçkisi</h2>', false)
            ->assertDontSee('value="amber-ve-sedir"', false);
    }
}
