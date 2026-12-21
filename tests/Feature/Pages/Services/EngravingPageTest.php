<?php

namespace Tests\Feature\Pages\Services;

use App\Models\LoyaltyAccount;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * The personal label page: the form adds the labelled product to the cart
 * (route cart.add), the price and days come from config('shop.label'), the
 * Gold question only while the Gold tier lists the free label.
 */
class EngravingPageTest extends ServicesPageTestCase
{
    #[Test]
    public function the_turkish_page_shows_the_label_form_for_a_guest(): void
    {
        $response = $this->get('/kisiye-ozel-etiket/')->assertOk();

        $this->assertTitle($response, 'Kişiye Özel Etiket');
        $response
            ->assertSee('action="'.route('cart.add').'"', false)
            ->assertSee('data-add-to-cart', false)
            ->assertSee('name="product" value="amber-ve-sedir"', false)
            ->assertSee('name="label_text"', false)
            ->assertSee('maxlength="28"', false)
            ->assertSee('name="label_style"', false)
            ->assertSee('name="label_confirm"', false)
            ->assertSee('Elif ile Can · 12.06.2027')
            ->assertSee('+'.money(config('shop.label.price')), false)
            ->assertSee('ürün 2 iş günü sonra kargoda')
            ->assertSee('Altın üyelere etiket ücretli mi?', false)
            ->assertSee('Siyah Tütün')
            ->assertSee('Kuru Gül')
            ->assertSee('href="'.route('services').'"', false);
    }

    #[Test]
    public function a_member_sees_the_same_public_page(): void
    {
        $user = User::factory()->create();
        LoyaltyAccount::factory()->silver()->for($user)->create();

        $this->actingAs($user)
            ->get('/kisiye-ozel-etiket/')
            ->assertOk()
            ->assertSee('Etiketinizi Yazın')
            ->assertSee('Altın üyelere etiket ücretli mi?', false);
    }

    #[Test]
    public function the_numbers_and_the_gold_question_follow_the_config(): void
    {
        config(['shop.label.price' => 20000, 'shop.label.days' => 3, 'loyalty.tiers.gold.benefits' => ['Her siparişte ücretsiz kargo']]);

        $this->get('/kisiye-ozel-etiket/')
            ->assertOk()
            ->assertSee('+'.money(20000), false)
            ->assertSee('ürün 3 iş günü sonra kargoda')
            ->assertDontSee('Altın üyelere etiket ücretli mi?', false);
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/personal-label/')->assertOk();

        $this->assertTitle($response, __('Kişiye Özel Etiket', [], 'en'));
        $response->assertSee(__('Etiketinizi Yazın', [], 'en'))->assertSee('name="product" value="amber-ve-sedir"', false);
    }
}
