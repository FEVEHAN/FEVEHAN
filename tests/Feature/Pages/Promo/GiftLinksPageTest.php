<?php

namespace Tests\Feature\Pages\Promo;

use App\Models\GiftCard;
use App\Models\GiftReceipt;
use App\Support\Localization\Locales;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

class GiftLinksPageTest extends PromoPageTestCase
{
    use SeedsCustomers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCustomers();
    }

    private function card(): GiftCard
    {
        return GiftCard::query()->where('code', 'HK7Q-2M9X-4PLD')->firstOrFail();
    }

    private function receipt(): GiftReceipt
    {
        return GiftReceipt::query()->where('number', 'HF-2026-000012')->firstOrFail();
    }

    public function test_the_gift_card_opens_from_its_signed_link(): void
    {
        $response = $this->get($this->card()->viewUrl('tr'));

        $response->assertOk();
        $this->assertTitle($response, 'Hediye Kartınız');
        $response->assertSee('Size Bir Hediye Kartı Var');
        $response->assertSee('Ayşe Kaya size '.money(100000).' değerinde bir hediye kartı gönderdi.');
        $response->assertSee('Ayşe’den');
        $response->assertSee('<footer>Ayşe</footer>', false);
        $response->assertSee('Yeni evin hayırlı olsun! Kokusunu sen seç diye düşündüm.');
        $response->assertSee('data-copy="HK7Q-2M9X-4PLD"', false);
        $response->assertSee('name="gift_card_code" value="HK7Q-2M9X-4PLD"', false);
        $response->assertSee('24 Kasım 2028');
        $response->assertSee('Ödeme adımında “Hediye Kartı” alanına kodu yapıştırın.');
        $response->assertSee('Kartınıza Sığan Kokular');
        $response->assertSee(money(25000).' bakiyeyle alabileceğiniz, en çok sevilen ürünler.');
        $response->assertSee('noindex', false);
    }

    public function test_the_gift_card_is_in_english(): void
    {
        $response = $this->get($this->card()->viewUrl('en'));

        $response->assertOk();
        $this->assertTitle($response, 'Your Gift Card');
        $response->assertSee('There’s a Gift Card for You');
    }

    public function test_what_is_left_on_a_partly_spent_card_stands_beside_its_amount(): void
    {
        $card = $this->card();

        $this->get($card->viewUrl('tr'))->assertOk()->assertSeeInOrder(['Tutar', money(100000), 'Kalan Bakiye', money(25000), 'Son Kullanma']);

        $card->forceFill(['balance' => $card->initial_amount])->save();

        $this->get($card->viewUrl('tr'))->assertOk()->assertDontSee('Kalan Bakiye')->assertSee(money(100000).' bakiyeyle alabileceğiniz');
    }

    /** @param array<string, mixed> $state */
    #[DataProvider('cardsThatCannotPay')]
    public function test_a_card_that_can_no_longer_pay_says_why_and_shows_no_code(array $state, string $title, string $englishTitle, string $step): void
    {
        $card = $this->card();
        $card->forceFill($state)->save();

        $response = $this->get($card->viewUrl('tr'))->assertOk();

        $this->assertTitle($response, 'Hediye Kartınız');
        $response->assertSee($title)
            ->assertSee($step)
            ->assertDontSee('HK7Q-2M9X-4PLD')
            ->assertDontSee('Hesabıma Ekle')
            ->assertDontSee('Nasıl Kullanılır?')
            ->assertDontSee('Kartınıza Sığan Kokular');

        $this->get($card->viewUrl('en'))->assertOk()->assertSee($englishTitle)->assertDontSee('HK7Q-2M9X-4PLD');
    }

    /** @return array<string, array{array<string, mixed>, string, string, string}> */
    public static function cardsThatCannotPay(): array
    {
        return [
            'closed' => [['is_active' => false], 'Bu Kart Kullanıma Kapalı', 'This Card Is Closed', 'Bize Yazın'],
            'expired' => [['expires_at' => '2025-11-24'], 'Kartın Süresi Doldu', 'The Card Has Expired', '24 Kasım 2025'],
            'spent' => [['balance' => 0], 'Kartın Bakiyesi Bitti', 'The Card Is Used Up', 'Alışverişe Başla'],
        ];
    }

    public function test_a_closed_card_names_neither_its_sender_nor_its_amount(): void
    {
        $card = $this->card();
        $card->forceFill(['is_active' => false])->save();

        $main = Str::between((string) $this->get($card->viewUrl('tr'))->assertOk()->getContent(), '<main', '</main>');

        $this->assertStringNotContainsString('Ayşe', $main);
        $this->assertStringNotContainsString(money(100000), $main);
    }

    public function test_an_unsigned_or_altered_gift_card_link_is_refused(): void
    {
        $card = $this->card();

        $this->get(route('gift-card-view', ['t' => $card->getRawOriginal('token')]))->assertForbidden();
        $this->get($card->viewUrl('tr').'x')->assertForbidden();
        $this->get(URL::signedRoute('gift-card-view', ['t' => 'yok']))->assertNotFound();
    }

    public function test_the_gift_receipt_opens_from_its_signed_link_without_prices(): void
    {
        $receipt = $this->receipt();
        $response = $this->get($receipt->viewUrl('tr'));

        $response->assertOk();
        $this->assertTitle($response, 'Hediye Fişi');
        $response->assertSee('Size Bir Hediye Var');
        $response->assertSee('Elif size bu ürünleri gönderdi. Fiyatlar bu fişte yazmaz.');
        $response->assertSee('<footer>Elif</footer>', false);
        $response->assertSee('data-copy="HF-2026-000012"', false);
        $response->assertSee('aria-label="Hediye fişinin karekodu, HF-2026-000012"', false);
        $response->assertSee('Değişim ya da iade için bu numara yeterli; fiş 14 Ocak 2027’ye kadar geçerli.');
        $response->assertSee('Elif’e haber verilmez; fiyat size de gösterilmez.');
        $response->assertSee('Tutar size hediye kartı olarak gelir; 2 yıl geçerlidir.');
        $response->assertSee(route('gift-return', ['mode' => 'exchange']), false);
        $response->assertSee(route('gift-return', ['mode' => 'credit']), false);
        $response->assertSee('noindex', false);

        $main = Str::between((string) $response->getContent(), '<main', '</main>');

        foreach ($receipt->order->items as $item) {
            $this->assertStringContainsString(e($item->name), $main);
            $this->assertStringNotContainsString(money((int) $item->unit_price), $main);
        }

        $this->assertStringNotContainsString('TL', strip_tags($main));
    }

    public function test_the_gift_receipt_is_in_english(): void
    {
        $response = $this->get($this->receipt()->viewUrl('en'));

        $response->assertOk();
        $this->assertTitle($response, 'Gift Receipt');
        $response->assertSee('You Have a Gift');
    }

    public function test_a_used_receipt_offers_no_exchange(): void
    {
        $receipt = $this->receipt();
        $receipt->forceFill(['used_at' => now()])->save();

        $response = $this->get($receipt->viewUrl('tr'));

        $response->assertOk();
        $response->assertSee('Bu Fiş Kullanıldı');
        $response->assertDontSee('Bakiyeye Çevir');
        $response->assertDontSee('kadar geçerli.');
    }

    public function test_an_unsigned_gift_receipt_link_is_refused(): void
    {
        $receipt = $this->receipt();

        $this->get(route('gift-receipt', ['t' => $receipt->getRawOriginal('token')]))->assertForbidden();
        $this->get(Locales::in('en', fn (): string => URL::signedRoute('gift-receipt', ['t' => 'yok'])))->assertNotFound();
    }
}
