<?php

namespace Tests\Feature\Pages\AccountOrders;

use App\Models\GiftCard;
use App\Models\Order;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** A bought gift card that has not gone out yet: the buyer corrects the recipient and the send day. */
class OrderGiftCardTest extends AccountOrdersTestCase
{
    private const ORDER = 'ORD-2026-000321';

    /** A card of the order being prepared, to be sent on 24 December. */
    private function waitingCard(array $attributes = [], ?Order $order = null): GiftCard
    {
        $order ??= $this->order(self::ORDER);

        return GiftCard::factory()->create([
            'order_item_id' => $order->items()->firstOrFail()->getKey(),
            'recipient_name' => 'Ayşe Kaya',
            'recipient_email' => 'ayse@example.com',
            'deliver_at' => '2026-12-24 10:00:00',
            'delivered_at' => null,
            ...$attributes,
        ]);
    }

    /** @return array<string, string> */
    private function recipient(array $overrides = []): array
    {
        return ['recipient_name' => 'Ayşe Demir', 'recipient_email' => 'Ayse.Demir@Example.com', 'send_date' => '2026-12-31', ...$overrides];
    }

    #[Test]
    public function the_order_page_offers_the_form_only_for_a_card_not_sent_yet(): void
    {
        $order = $this->order(self::ORDER);
        $waiting = $this->waitingCard();
        $sent = $this->waitingCard(['recipient_email' => 'gitti@example.com', 'delivered_at' => now()]);

        $this->actingAs($this->elif)->get(route('order-detail', $order))->assertOk()
            ->assertSee('Gönderilmeyi Bekleyen Hediye Kartları')
            ->assertSee('action="'.route('order-gift-card.update', [$order, $waiting]).'"', false)
            ->assertSee('value="ayse@example.com"', false)
            ->assertSee('value="2026-12-24"', false)
            ->assertDontSee(route('order-gift-card.update', [$order, $sent]), false)
            ->assertDontSee('gitti@example.com');
    }

    #[Test]
    public function an_order_without_a_waiting_card_has_no_gift_card_section(): void
    {
        $this->actingAs($this->elif)->get(route('order-detail', $this->order(self::ORDER)))->assertOk()
            ->assertDontSee('Gönderilmeyi Bekleyen Hediye Kartları');
    }

    #[Test]
    public function the_buyer_changes_the_recipient_and_the_send_day(): void
    {
        $order = $this->order(self::ORDER);
        $card = $this->waitingCard();

        $this->actingAs($this->elif)
            ->post(route('order-gift-card.update', [$order, $card]), $this->recipient())
            ->assertStatus(303)
            ->assertRedirect(route('order-detail', $order))
            ->assertSessionHas('status');

        $card->refresh();
        $this->assertSame('Ayşe Demir', $card->recipient_name);
        $this->assertSame('ayse.demir@example.com', $card->recipient_email);
        $this->assertSame('2026-12-31 10:00:00', $card->deliver_at->toDateTimeString());
        $this->assertNull($card->delivered_at);
    }

    #[Test]
    public function the_buyer_changes_or_removes_the_recipients_phone(): void
    {
        $order = $this->order(self::ORDER);
        $card = $this->waitingCard(['recipient_phone' => '+905321112233']);

        $this->actingAs($this->elif)->get(route('order-detail', $order))->assertOk()->assertSee('name="recipient_phone"', false);

        $this->actingAs($this->elif)
            ->post(route('order-gift-card.update', [$order, $card]), $this->recipient(['recipient_phone' => '0 533 444 55 66', 'recipient_phone_country' => 'TR']))
            ->assertSessionHasNoErrors();
        $this->assertSame('+905334445566', $card->refresh()->recipient_phone);

        $this->actingAs($this->elif)
            ->post(route('order-gift-card.update', [$order, $card]), $this->recipient(['recipient_phone' => '', 'recipient_phone_country' => 'TR']))
            ->assertSessionHasNoErrors();
        $this->assertNull($card->refresh()->recipient_phone);
    }

    #[Test]
    public function a_card_bought_for_oneself_is_not_asked_a_phone(): void
    {
        $order = $this->order(self::ORDER);
        $this->waitingCard(['recipient_email' => $order->email]);

        $this->actingAs($this->elif)->get(route('order-detail', $order))->assertOk()
            ->assertSee('name="recipient_email"', false)
            ->assertDontSee('name="recipient_phone"', false);
    }

    #[Test]
    public function an_empty_send_day_sends_the_card_as_soon_as_it_may_go(): void
    {
        $card = $this->waitingCard();

        $this->actingAs($this->elif)
            ->post(route('order-gift-card.update', [$this->order(self::ORDER), $card]), $this->recipient(['send_date' => '']))
            ->assertStatus(303);

        $this->assertNull($card->refresh()->deliver_at);
    }

    /** @return array<string, array{0: array<string, string>, 1: string}> */
    public static function refusedInput(): array
    {
        return [
            'no name' => [['recipient_name' => ''], 'recipient_name'],
            'not an address' => [['recipient_email' => 'ayse-at-example'], 'recipient_email'],
            'yesterday' => [['send_date' => '2026-12-16'], 'send_date'],
            'more than a year on' => [['send_date' => '2027-12-18'], 'send_date'],
            'not a day' => [['send_date' => '31.12.2026'], 'send_date'],
            'not a mobile number' => [['recipient_phone' => '0216 111 22 33', 'recipient_phone_country' => 'TR'], 'recipient_phone'],
        ];
    }

    /** @param  array<string, string>  $input */
    #[Test]
    #[DataProvider('refusedInput')]
    public function a_wrong_field_is_refused_and_the_card_stays_as_it_was(array $input, string $field): void
    {
        $order = $this->order(self::ORDER);
        $card = $this->waitingCard();

        $this->actingAs($this->elif)
            ->from(route('order-detail', $order))
            ->post(route('order-gift-card.update', [$order, $card]), $this->recipient($input))
            ->assertRedirect(route('order-detail', $order))
            ->assertSessionHasErrors($field);

        $card->refresh();
        $this->assertSame('Ayşe Kaya', $card->recipient_name);
        $this->assertSame('ayse@example.com', $card->recipient_email);
        $this->assertSame('2026-12-24', $card->deliver_at->toDateString());
    }

    #[Test]
    public function the_last_allowed_send_day_is_a_year_from_today(): void
    {
        $card = $this->waitingCard();

        $this->actingAs($this->elif)
            ->post(route('order-gift-card.update', [$this->order(self::ORDER), $card]), $this->recipient(['send_date' => '2027-12-17']))
            ->assertSessionHasNoErrors();

        $this->assertSame('2027-12-17', $card->refresh()->deliver_at->toDateString());
    }

    #[Test]
    public function a_card_already_sent_is_not_changed(): void
    {
        $order = $this->order(self::ORDER);
        $card = $this->waitingCard(['delivered_at' => now()->subHour()]);

        $this->actingAs($this->elif)
            ->post(route('order-gift-card.update', [$order, $card]), $this->recipient())
            ->assertStatus(303)
            ->assertRedirect(route('order-detail', $order))
            ->assertSessionHas('warning')
            ->assertSessionMissing('status');

        $this->assertSame('ayse@example.com', $card->refresh()->recipient_email);
    }

    #[Test]
    public function the_card_of_a_cancelled_order_is_not_changed_and_not_offered(): void
    {
        $order = $this->order(self::ORDER);
        $card = $this->waitingCard();
        $order->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();

        $this->actingAs($this->elif)->get(route('order-detail', $order))->assertOk()
            ->assertDontSee('Gönderilmeyi Bekleyen Hediye Kartları');

        $this->actingAs($this->elif)
            ->post(route('order-gift-card.update', [$order, $card]), $this->recipient())
            ->assertSessionHas('warning');

        $this->assertSame('ayse@example.com', $card->refresh()->recipient_email);
    }

    #[Test]
    public function another_customer_cannot_change_the_card(): void
    {
        $order = $this->order(self::ORDER);
        $card = $this->waitingCard();

        $this->actingAs($this->stranger())
            ->post(route('order-gift-card.update', [$order, $card]), $this->recipient())
            ->assertNotFound();

        $this->assertSame('ayse@example.com', $card->refresh()->recipient_email);
    }

    #[Test]
    public function a_card_of_another_order_is_not_found_under_this_order(): void
    {
        $own = $this->order(self::ORDER);
        $foreign = GiftCard::factory()->create(['recipient_email' => 'baska@example.com', 'delivered_at' => null, 'order_item_id' => null]);
        $elsewhere = $this->waitingCard(['recipient_email' => 'oteki@example.com'], $this->order('ORD-2026-000301'));

        foreach ([$foreign, $elsewhere] as $card) {
            $this->actingAs($this->elif)
                ->post(route('order-gift-card.update', [$own, $card]), $this->recipient())
                ->assertNotFound();
        }

        $this->assertSame('baska@example.com', $foreign->refresh()->recipient_email);
        $this->assertSame('oteki@example.com', $elsewhere->refresh()->recipient_email);
    }

    #[Test]
    public function a_visitor_is_sent_to_sign_in(): void
    {
        $order = $this->order(self::ORDER);
        $card = $this->waitingCard();

        $this->post(route('order-gift-card.update', [$order, $card]), $this->recipient())->assertRedirect(route('login'));

        $this->assertSame('ayse@example.com', $card->refresh()->recipient_email);
    }
}
