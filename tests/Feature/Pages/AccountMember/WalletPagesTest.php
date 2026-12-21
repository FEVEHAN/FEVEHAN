<?php

namespace Tests\Feature\Pages\AccountMember;

use App\Events\SavedCardRemoved;
use App\Models\GiftCard;
use App\Models\PaymentMethod;
use App\Models\StockAlert;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;

/** Saved cards, the gift card balance and stock notifications. */
class WalletPagesTest extends AccountMemberTestCase
{
    private function card(string $last4): PaymentMethod
    {
        return PaymentMethod::query()->where('user_id', $this->elif->getKey())->where('last4', $last4)->firstOrFail();
    }

    #[Test]
    public function the_cards_page_lists_the_cards_and_the_gift_balance(): void
    {
        $response = $this->actingAs($this->elif)->get(route('payment-methods'))->assertOk();

        $this->assertTitle($response, 'Kayıtlı Kartlarım');
        $response->assertSee('4242')
            ->assertSee('1881')
            ->assertSee('name="gift_card_code"', false)
            ->assertSee('Son gün 24 Kasım 2028');

        $english = $this->actingAs($this->elif)->get(route('en.payment-methods'))->assertOk();
        $this->assertTitle($english, $this->english('Kayıtlı Kartlarım'));
    }

    #[Test]
    public function another_card_becomes_the_default(): void
    {
        $second = $this->card('1881');

        $this->actingAs($this->elif)
            ->post(route('payment-methods.default', $second))
            ->assertStatus(303)
            ->assertRedirect(route('payment-methods'));

        $this->assertTrue($second->fresh()->is_default);
        $this->assertFalse($this->card('4242')->is_default);
    }

    #[Test]
    public function removing_the_default_card_tells_the_provider_and_promotes_another(): void
    {
        Event::fake([SavedCardRemoved::class]);
        $first = $this->card('4242');

        $this->actingAs($this->elif)
            ->delete(route('payment-methods.destroy', $first))
            ->assertStatus(303)
            ->assertSessionHas('status');

        $this->assertModelMissing($first);
        $this->assertTrue($this->card('1881')->is_default);
        Event::assertDispatched(SavedCardRemoved::class, fn (SavedCardRemoved $event): bool => $event->user->is($this->elif));
    }

    #[Test]
    public function someone_elses_card_is_not_found(): void
    {
        Event::fake([SavedCardRemoved::class]);
        $card = $this->card('4242');
        $stranger = $this->stranger();

        $this->actingAs($stranger)->post(route('payment-methods.default', $card))->assertNotFound();
        $this->actingAs($stranger)->delete(route('payment-methods.destroy', $card))->assertNotFound();

        $this->assertModelExists($card);
        Event::assertNotDispatched(SavedCardRemoved::class);
    }

    #[Test]
    public function a_gift_card_is_added_by_its_code(): void
    {
        $stranger = $this->stranger();
        $card = GiftCard::query()->forceCreate([
            'code' => 'AB12-CD34-EF56',
            'initial_amount' => 50000,
            'balance' => 50000,
            'expires_at' => '2028-12-18',
            'token' => str_repeat('a', 64),
        ]);

        $this->actingAs($stranger)
            ->post(route('payment-methods.gift-card'), ['gift_card_code' => 'ab12 cd34 ef56'])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $this->assertTrue($card->fresh()->user_id === $stranger->getKey());

        $this->actingAs($this->elif)
            ->post(route('payment-methods.gift-card'), ['gift_card_code' => 'AB12-CD34-EF56'])
            ->assertSessionHasErrors('gift_card_code');

        $this->actingAs($this->elif)
            ->post(route('payment-methods.gift-card'), ['gift_card_code' => 'ZZZZ-ZZZZ-ZZZZ'])
            ->assertSessionHasErrors('gift_card_code');
    }

    #[Test]
    public function the_stock_alerts_page_lists_what_is_followed(): void
    {
        $response = $this->actingAs($this->elif)->get(route('stock-alerts'))->assertOk();

        $this->assertTitle($response, 'Stok Bildirimlerim');
        $response->assertSeeInOrder(['Beyaz Kil', 'Stokta', 'İlk Kar', 'Yakında', 'Sabun Çiçeği', 'Bekleniyor'])
            ->assertSee('450 g boyutu yeniden stokta; bildiriminiz 15 Aralık’ta gönderildi.')
            ->assertSee('name="size" value="MUM-BKI-450"', false)
            ->assertSee('Beyaz Ada Çayı');

        $english = $this->actingAs($this->elif)->get(route('en.stock-alerts'))->assertOk();
        $this->assertTitle($english, $this->english('Stok Bildirimlerim'));
        $english->assertSee($this->english('Yeni üretimin tarihi kesinleşince yazarız.'));
    }

    #[Test]
    public function a_stock_alert_is_removed(): void
    {
        $alert = StockAlert::query()->where('user_id', $this->elif->getKey())->firstOrFail();

        $this->actingAs($this->elif)
            ->post(route('stock-alerts.remove', $alert))
            ->assertStatus(303)
            ->assertRedirect(route('stock-alerts'));

        $this->assertModelMissing($alert);

        $other = StockAlert::query()->where('user_id', $this->elif->getKey())->firstOrFail();

        $this->actingAs($this->elif)->delete(route('stock-alerts.destroy', $other))->assertStatus(303);
        $this->assertModelMissing($other);
    }

    #[Test]
    public function someone_elses_stock_alert_is_not_found(): void
    {
        $alert = StockAlert::query()->where('user_id', $this->elif->getKey())->firstOrFail();

        $this->actingAs($this->stranger())->post(route('stock-alerts.remove', $alert))->assertNotFound();

        $this->assertModelExists($alert);
    }
}
