<?php

namespace Tests\Feature\Pages\Promo;

use App\Models\GiftCard;
use App\Models\GiftReceipt;
use App\Support\Localization\Locales;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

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
    }

    public function test_an_unsigned_gift_receipt_link_is_refused(): void
    {
        $receipt = $this->receipt();

        $this->get(route('gift-receipt', ['t' => $receipt->getRawOriginal('token')]))->assertForbidden();
        $this->get(Locales::in('en', fn (): string => URL::signedRoute('gift-receipt', ['t' => 'yok'])))->assertNotFound();
    }
}
