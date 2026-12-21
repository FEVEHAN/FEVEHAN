<?php

namespace Tests\Feature\Pages\Promo;

use App\Http\Controllers\Shop\GiftCardController;
use App\Models\GiftCard;
use App\Support\Localization\Locales;
use Illuminate\Support\Facades\RateLimiter;

class GiftCardBalancePageTest extends PromoPageTestCase
{
    use SeedsCustomers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCustomers();
        RateLimiter::clear('gift-card-balance:127.0.0.1');
    }

    public function test_the_page_asks_for_the_code_in_turkish(): void
    {
        $response = $this->get(route('gift-card-balance'));

        $response->assertOk();
        $this->assertTitle($response, 'Hediye Kartı Bakiyesi');
        $response->assertSee('Kodu Girin');
        $response->assertSee('E-postadaki 12 karakterli kod; tireler isteğe bağlı.');
        $response->assertSee('Güvenliğiniz için arka arkaya 5 hatalı denemeden sonra sorgulama 15 dakika durdurulur.');
        $response->assertSee('Bakiyeniz Nasıl Kullanılır?');
        $response->assertDontSee('Hediye Kartı Hareketleri');
        $response->assertSee('"@type": "BreadcrumbList"', false);
    }

    public function test_the_page_is_in_english(): void
    {
        $response = $this->get(Locales::in('en', fn (): string => route('gift-card-balance')));

        $response->assertOk();
        $this->assertTitle($response, 'Gift Card Balance');
        $response->assertSee('Show Balance');
    }

    public function test_a_code_typed_loosely_shows_the_card_without_the_code_in_the_address(): void
    {
        $response = $this->post(route('gift-card-balance.check'), ['code' => 'hk7q 2m9x4pld']);

        $response->assertStatus(303);
        $response->assertRedirect(route('gift-card-balance'));
        $this->assertStringNotContainsStringIgnoringCase('4PLD', (string) $response->headers->get('Location'));

        $page = $this->get(route('gift-card-balance'));

        $page->assertOk();
        $page->assertSee('Geçerli');
        $page->assertSee(money(25000));
        $page->assertSee(money(100000).' yüklendi, '.money(75000).' kullanıldı.');
        $page->assertSee('24 Kasım 2028');
        $page->assertSee('<dd translate="no">4PLD</dd>', false);
        $page->assertSee('Hediye Kartı Hareketleri');
        $page->assertSee('Sipariş ORD-2026-000287');
        $page->assertSee('−'.money(75000));
        $page->assertSee('Kart yüklendi');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));

        $this->get(route('gift-card-balance'))->assertDontSee('Hediye Kartı Hareketleri');
    }

    public function test_an_unknown_code_is_refused_under_the_field(): void
    {
        $response = $this->from(route('gift-card-balance'))->post(route('gift-card-balance.check'), ['code' => 'AAAA-BBBB-CCCC']);

        $response->assertRedirect(route('gift-card-balance'));
        $response->assertSessionHasErrors(['code' => 'Bu kodla bir hediye kartı bulamadık. Kodu e-postadaki gibi yazın.']);
    }

    public function test_an_empty_code_is_refused(): void
    {
        $this->post(route('gift-card-balance.check'), ['code' => ''])
            ->assertSessionHasErrors(['code' => 'Hediye kartı kodunu yazın.']);
    }

    public function test_the_check_pauses_after_five_wrong_codes(): void
    {
        foreach (range(1, GiftCardController::MAX_ATTEMPTS) as $attempt) {
            $this->post(route('gift-card-balance.check'), ['code' => 'AAAA-BBBB-CCC'.$attempt]);
        }

        $this->post(route('gift-card-balance.check'), ['code' => 'HK7Q-2M9X-4PLD'])
            ->assertSessionHasErrors(['code' => 'Çok fazla hatalı deneme yapıldı. 15 dakika sonra yeniden deneyin.']);
    }

    public function test_an_expired_card_says_so(): void
    {
        $card = GiftCard::factory()->expired()->partlySpent(10000)->create();

        $this->post(route('gift-card-balance.check'), ['code' => $card->code])->assertStatus(303);

        $this->get(route('gift-card-balance'))->assertSee('Süresi Doldu');
    }
}
