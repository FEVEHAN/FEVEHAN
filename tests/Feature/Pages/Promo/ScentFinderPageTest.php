<?php

namespace Tests\Feature\Pages\Promo;

use App\Domain\ScentFinder\ScentFinder;
use App\Livewire\ScentFinder as ScentFinderComponent;
use App\Models\Product;
use App\Models\User;
use App\Support\Localization\Locales;
use Livewire\Livewire;

/**
 * The scent finder and its result (templates scent-finder,
 * scent-finder-result; decisions 0118, 0119): the form, the ranking, the
 * honest match lines, the answers in the address and the scent profile.
 */
class ScentFinderPageTest extends PromoPageTestCase
{
    private const ANSWERS = ['room' => 'living', 'time' => 'evening', 'family' => 'woody', 'strength' => 'medium', 'type' => 'any'];

    public function test_the_finder_asks_five_questions_beside_the_profile(): void
    {
        $response = $this->get(route('scent-finder'));

        $this->assertTitle($response->assertOk(), 'Koku Bulucu: Size Hangi Koku Uygun?')
            ->assertSee('<link rel="canonical" href="'.shop_url('koku-bulucu/').'">', false)
            ->assertSee('"@type": "FAQPage"', false)
            ->assertSee('"@type": "BreadcrumbList"', false)
            ->assertSee('<h1 class="title-lg">Size Hangi Koku Uygun?</h1>', false)
            ->assertSee('<form class="quiz" action="'.route('scent-finder-result').'" data-steps>', false)
            ->assertSee('<span class="quiz__count">Soru 5 / 5</span><span class="title-md">Hangi ürün türünü tercih edersiniz?</span>', false)
            ->assertSee("value=\"living\" required data-effect=\"Geniş alan: kokusu 20–30\u{00A0}m²’yi dolduranlar.\"", false)
            ->assertSee('<span class="quiz-option__swatch swatch--woody" aria-hidden="true"></span>', false)
            ->assertSee('<span class="quiz-option__title">Odunsu</span><span class="quiz-option__text">Sedir, amber, paçuli</span>', false)
            ->assertSee('value="woody" required data-effect="Sedir, sandal ağacı, amber."', false)
            ->assertSee('<span class="meter" data-level="3" aria-hidden="true">', false)
            ->assertSee('<button class="button button--primary" type="submit" data-steps-submit>', false)
            ->assertSee('Sonucu Göster')
            ->assertSee('<span class="quiz-summary__value" data-summary-value>Henüz seçilmedi</span>', false)
            ->assertDontSee('data-effect="Sedir, sandal ağacı, amber." checked', false)
            ->assertSee('Nasıl Çalışır?')
            ->assertSee('<h2 class="title-md" id="qf-sample">Örnek Sonuç</h2>', false)
            ->assertSee('href="'.e(route('scent-finder-result', self::ANSWERS)).'"', false)
            ->assertSeeInOrder(['Sıcak Amber', '5 yanıtınızın 5’i uyuyor', 'Amber ve Sedir', "5 yanıtınızın 4’ü uyuyor\u{00A0}· daha yoğun", 'Paçuli'], false)
            ->assertSee('Salona ne alacağımı bilmiyordum; Sıcak Amber’i önerdi, şimdi ikinci şişedeyim.')
            ->assertSee('<a href="'.route('gift-guide').'">hediye rehberinde</a>', false);
    }

    public function test_the_finder_checks_the_answers_in_the_address(): void
    {
        $this->get(route('scent-finder', ['room' => 'bath', 'time' => 'noon', 'family' => 'woody']))
            ->assertOk()
            ->assertSee('value="bath" required data-effect="Küçük ve nemli: ferah, temiz kokular." checked', false)
            ->assertSee('<p class="status status--success" data-steps-effect aria-live="polite">Küçük ve nemli: ferah, temiz kokular.</p>', false)
            ->assertSee('<li class="quiz-summary__item" data-done>', false)
            ->assertSee('data-summary-value>Banyo</span>', false)
            ->assertDontSee('value="noon"', false);
    }

    public function test_the_finder_shows_no_form_until_products_have_their_scent_details(): void
    {
        Product::query()->update(['scent_family_id' => null]);

        $this->get(route('scent-finder'))
            ->assertOk()
            ->assertSee('Koku Bulucu Hazırlanıyor')
            ->assertSee('href="'.route('selection-guide').'"', false)
            ->assertDontSee('class="quiz"', false);
    }

    public function test_the_finder_speaks_english(): void
    {
        $response = $this->get(Locales::in('en', fn () => route('scent-finder')));

        $response->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertSee('<span class="quiz__count">Question 1 / 5</span>', false)
            ->assertSee('Not chosen yet')
            ->assertSee('Matches all 5 of your answers');
    }

    public function test_the_livewire_form_keeps_only_known_answers(): void
    {
        Livewire::test(ScentFinderComponent::class, ['answers' => ['room' => 'kitchen', 'type' => 'boat', 'family' => 'woody']])
            ->assertSet('answers', ['room' => 'kitchen', 'family' => 'woody'])
            ->assertSee('data-summary-value>Mutfak', false);
    }

    public function test_the_result_ranks_by_the_five_answers(): void
    {
        $response = $this->get(route('scent-finder-result', self::ANSWERS));

        $response->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('<title>Koku Bulucu Sonucu · '.config('shop.brand').'</title>', false)
            ->assertSee('<meta name="description" content="Koku bulucu sonucu: odunsu kokular, yanıtlarınıza göre sıralanmış üç öneri.">', false)
            ->assertSee('<h1 class="title-lg">Size Odunsu Kokular Uygun</h1>', false)
            ->assertSee('Akşam kullanımına, salon için orta yoğunlukta odunsu bir koku: sedir, sandal ağacı, amber. Üç öneriyi tüm türlerden, size en çok uyandan başlayarak sıraladık.')
            ->assertSee('data-share data-share-url="'.e(shop_url('koku-bulucu/sonuc/').'?room=living&time=evening&family=woody&strength=medium&type=any').'"', false)
            ->assertSeeInOrder(['Sıcak Amber', '5 yanıtınızın 5’i uyuyor', 'Amber ve Sedir', 'Paçuli', 'Yanıtlarınız'], false)
            ->assertSee('<a class="text-link kv__action" href="'.e(route('scent-finder', self::ANSWERS)).'#step-3">Değiştir<span class="visually-hidden">: koku</span></a>', false)
            ->assertSee("Keşif setiyle en sevilen beş kokuyu evde deneyin; seti aldıktan sonra e-postanıza 300\u{00A0}TL indirim kodu gelir.")
            ->assertSee('Sonucunuzu Saklayın')
            ->assertSee('Odunsu kokulara yakın aileler: baharatlı, tatlı, isli.')
            ->assertSeeInOrder(['Bal ve Vanilya', "5 yanıtınızın 4’ü uyuyor\u{00A0}· tatlı", 'Siyah Tütün', "5 yanıtınızın 3’ü uyuyor\u{00A0}· isli, daha yoğun"], false);

        $this->assertSame(route('scent-finder-result', self::ANSWERS), session('url.intended'));
    }

    public function test_the_result_says_how_a_product_differs(): void
    {
        $this->get(route('scent-finder-result', ['room' => 'bath', 'time' => 'morning', 'family' => 'fresh', 'strength' => 'light', 'type' => 'candle']))
            ->assertOk()
            ->assertSee('Size Taze Kokular Uygun')
            ->assertSee('Sabah kullanımına, banyo için hafif yoğunlukta taze bir koku: incir yaprağı, yeşil çay, limon otu. Üç öneriyi kokulu mum türünden, size en çok uyandan başlayarak sıraladık.')
            ->assertSee("5 yanıtınızın 4’ü uyuyor\u{00A0}· tütsü", false);
    }

    public function test_an_unfinished_result_goes_back_to_the_open_question(): void
    {
        $this->get(route('scent-finder-result', ['room' => 'living', 'time' => 'evening', 'family' => 'nope']))
            ->assertRedirect(route('scent-finder', ['room' => 'living', 'time' => 'evening']).'#step-3');
    }

    public function test_the_result_speaks_english(): void
    {
        $this->get(Locales::in('en', fn () => route('scent-finder-result', self::ANSWERS)))
            ->assertOk()
            ->assertSee('<h1 class="title-lg">Woody Scents Suit You</h1>', false)
            ->assertSee('A woody scent of medium strength for the living room, for the evening: cedar, sandalwood, amber. We picked three from every type, best match first.')
            ->assertSee('Scent Finder result: woody scents, three picks ranked by your answers.')
            ->assertSee("Matches 4 of your 5 answers\u{00A0}· stronger", false)
            ->assertSee("Matches 3 of your 5 answers\u{00A0}· smoky, stronger", false)
            ->assertSee('Families close to woody: spicy, sweet, smoky.')
            ->assertSee('Change<span class="visually-hidden">: scent</span>', false)
            ->assertSee("a TRY\u{00A0}300 discount code arrives by email", false);
    }

    public function test_a_signed_in_customer_keeps_the_result_in_the_scent_profile(): void
    {
        $user = User::factory()->create(['scent_profile' => ['families' => ['spicy'], 'rooms' => ['bedroom']]]);

        $this->actingAs($user)
            ->get(route('scent-finder-result', self::ANSWERS))
            ->assertOk()
            ->assertSee('Sonucunuz Koku Profilinize Eklendi')
            ->assertDontSee('Sonucunuzu Saklayın');

        $profile = $user->fresh()->scent_profile;

        $this->assertSame(['woody', 'spicy'], $profile['families']);
        $this->assertSame(['bedroom', 'living'], $profile['rooms']);
        $this->assertSame('medium', $profile['strength']);
        $this->assertSame(self::ANSWERS, $profile['finder']);
        $this->assertFalse(app(ScentFinder::class)->remember($user->fresh(), app(ScentFinder::class)->answers(self::ANSWERS)));
    }
}
