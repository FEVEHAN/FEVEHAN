<?php

namespace Tests\Feature\Pages\Services;

use App\Domain\Content\Pages\RefillProgramPage;
use App\Models\Product;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * The refill programme: the refill's price and its saving against a new
 * diffuser from the catalogue, the points per container and the
 * subscription discount from config.
 */
class RefillProgramPageTest extends ServicesPageTestCase
{
    #[Test]
    public function the_turkish_page_shows_the_programme(): void
    {
        $response = $this->get('/dolum-programi/')->assertOk();
        $refill = Product::query()->where('slug->tr', RefillProgramPage::REFILL)->firstOrFail();

        $this->assertTitle($response, 'Dolum Programı');
        $response
            ->assertSee('Bize ulaşan her boş kap için 50 puan.')
            ->assertSee('%34 uygun')
            ->assertSee('Yeni şişeden %34 daha ucuz')
            ->assertSee('Abonelikte %10 ek indirim')
            ->assertSee(money($refill->price))
            ->assertSee('id="rf-plan-refill"', false)
            ->assertSee('href="'.$refill->category->url.'"', false)
            ->assertSee('href="'.route('returns').'"', false)
            ->assertSee('href="'.$refill->url.'"', false)
            ->assertSee('Kuru Gül')
            ->assertSee('Sıcak Amber');
    }

    #[Test]
    public function a_member_sees_the_same_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/dolum-programi/')
            ->assertOk()
            ->assertSee('İki Yolla Katılın')
            ->assertSee('Boş Kap Nasıl Gönderilir?');
    }

    #[Test]
    public function the_points_and_the_discount_follow_the_config(): void
    {
        config(['loyalty.container' => 75, 'shop.subscription.discount' => 12]);

        $this->get('/dolum-programi/')
            ->assertOk()
            ->assertSee('Her kap için 75 puan')
            ->assertSee('Abonelikte %12 ek indirim')
            ->assertSee('%12 indirim, kargo ücretsiz');
    }

    #[Test]
    public function the_saving_is_the_refill_against_a_new_diffuser(): void
    {
        $this->assertSame(34, RefillProgramPage::saving(79000, 119000));
        $this->assertSame(0, RefillProgramPage::saving(79000, 79000));
        $this->assertSame(0, RefillProgramPage::saving(null, 119000));
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/refill-programme/')->assertOk();

        $this->assertTitle($response, __('Dolum Programı', [], 'en'));
        $response->assertSee(__('İki Yolla Katılın', [], 'en'))->assertSee('34%');
    }
}
