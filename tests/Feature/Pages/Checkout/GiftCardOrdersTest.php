<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Notifications\Automations\GiftCardDelivery;
use App\Domain\Notifications\Sms\SendSms;
use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Returns\ReturnRequestService;
use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use App\Events\ReturnRefunded;
use App\Events\ReturnRequested;
use App\Mail\GiftCardReceived;
use App\Mail\GiftCardSent;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Gift cards and orders (the gift card terms): a part of an order paid
 * with a gift card goes back to that card when the order is returned; a
 * card bought for someone reaches them on the chosen day with a short text
 * message, one bought “for myself” reaches the buyer; a card bought with an
 * order that is cancelled is closed.
 */
class GiftCardOrdersTest extends CheckoutTestCase
{
    /**
     * A delivered order of two candles of 1.000 TL: $onCard of it paid
     * with a gift card, the rest by card.
     *
     * @return array{Order, OrderItem, OrderItem, GiftCard}
     */
    private function orderPaidWithGiftCard(int $onCard): array
    {
        $card = GiftCard::factory()->create(['initial_amount' => 250000, 'balance' => 250000 - $onCard, 'is_active' => true]);
        $order = Order::factory()->delivered()->create([
            'subtotal' => 200000, 'shipping_total' => 0, 'grand_total' => 200000, 'gift_card_total' => $onCard,
        ]);
        $first = OrderItem::factory()->for($order)->create(['unit_price' => 100000]);
        $second = OrderItem::factory()->for($order)->create(['unit_price' => 100000]);
        GiftCardTransaction::query()->create(['gift_card_id' => $card->id, 'order_id' => $order->id, 'amount' => -$onCard, 'balance_after' => $card->balance]);

        if ($onCard < 200000) {
            Payment::factory()->for($order)->create(['status' => PaymentStatus::Paid, 'amount' => 200000 - $onCard, 'refunded_amount' => 0]);
        }

        return [$order, $first, $second, $card];
    }

    /** @param  array<int, int>  $quantities */
    private function refund(Order $order, array $quantities): int
    {
        Event::fake([ReturnRequested::class, ReturnRefunded::class]);
        $transitions = app(OrderStatusTransitions::class);
        $return = app(ReturnRequestService::class)->create($order->fresh(), $quantities, [], 'drop_off', 'original');
        $amount = $transitions->suggestedRefund($return);
        $return->forceFill(['status' => ReturnStatus::Inspecting])->save();
        $transitions->refundReturn($return, $amount);

        return $amount;
    }

    public function test_an_order_paid_wholly_with_a_gift_card_goes_back_to_the_card(): void
    {
        [$order, $first, $second, $card] = $this->orderPaidWithGiftCard(200000);

        $this->assertSame(200000, $this->refund($order, [$first->id => 1, $second->id => 1]));

        $this->assertSame(250000, $card->fresh()->balance);
        $this->assertDatabaseHas('gift_card_transactions', ['gift_card_id' => $card->id, 'order_id' => $order->id, 'amount' => 200000, 'balance_after' => 250000]);
    }

    public function test_a_partly_card_paid_order_gives_the_money_back_first_and_the_rest_to_the_card_without_loading_twice(): void
    {
        [$order, $first, $second, $card] = $this->orderPaidWithGiftCard(80000);
        $payment = Payment::query()->where('order_id', $order->id)->sole();

        $this->assertSame(100000, $this->refund($order, [$first->id => 1]));
        $this->assertSame(100000, $payment->fresh()->refunded_amount);
        $this->assertSame(170000, $card->fresh()->balance);

        $this->assertSame(100000, $this->refund($order, [$second->id => 1]));
        $this->assertSame(120000, $payment->fresh()->refunded_amount);
        $this->assertSame(PaymentStatus::Refunded, $payment->fresh()->status);
        $this->assertSame(250000, $card->fresh()->balance);

        $transitions = app(OrderStatusTransitions::class);
        $this->assertSame(0, $transitions->refundableAmount($order->fresh()));
        $this->assertSame(0, $transitions->returnableAmount($order->fresh()));
    }

    public function test_a_return_cannot_be_refunded_above_the_payments_and_the_card_spend(): void
    {
        Event::fake([ReturnRequested::class, ReturnRefunded::class]);
        [$order, $first] = $this->orderPaidWithGiftCard(80000);
        $transitions = app(OrderStatusTransitions::class);
        $return = app(ReturnRequestService::class)->create($order, [$first->id => 1], [], 'drop_off', 'original');
        $return->forceFill(['status' => ReturnStatus::Inspecting])->save();

        $this->expectExceptionMessage('İade tutarı iade edilebilir tutarı aşıyor.');

        $transitions->refundReturn($return, 200001);
    }

    /**
     * The gift card form, sent to the cart, ordered and paid by transfer.
     *
     * @param  array<string, string>  $form
     */
    private function buyGiftCard(array $form): Order
    {
        $product = Product::factory()->giftCard()->create(['status' => 'active', 'availability' => 'available', 'published_at' => now()->subMonth()]);
        ProductVariant::factory()->for($product)->create(['price' => 50000, 'stock' => null, 'is_default' => true]);

        $this->post(route('cart.add'), ['product' => (string) $product->id, 'amount' => '500', ...$form])->assertSessionHasNoErrors();
        $this->post(route('checkout.store'), $this->guestForm())->assertStatus(303);

        return app(OrderStatusTransitions::class)->markPaid(Order::query()->firstOrFail(), User::factory()->create());
    }

    /** @return array<string, string> */
    private function giftFor(array $overrides = []): array
    {
        return ['delivery' => 'email', 'recipient_name' => 'Zeynep Kaya', 'recipient_email' => 'zeynep@example.com', 'recipient_phone' => '0533 444 55 66', 'recipient_phone_country' => 'TR', ...$overrides];
    }

    public function test_a_gift_card_reaches_its_recipient_by_email_and_a_short_sms_without_the_code(): void
    {
        Mail::fake();
        Queue::fake([SendSms::class]);

        $this->buyGiftCard($this->giftFor());
        app(GiftCardDelivery::class)->deliverDue();

        $card = GiftCard::query()->sole();
        $this->assertSame('+905334445566', $card->recipient_phone);
        $this->assertNotNull($card->delivered_at);
        Mail::assertQueued(GiftCardReceived::class, fn (GiftCardReceived $mail): bool => $mail->hasTo('zeynep@example.com'));
        Mail::assertQueued(GiftCardSent::class, fn (GiftCardSent $mail): bool => $mail->hasTo('elif.demir@fevehan.com'));
        $this->assertSame(1, NotificationLog::query()->where('channel', 'sms')->where('template', 'gift-card-received')->count());
        Queue::assertPushed(SendSms::class, fn (SendSms $job): bool => $job->phone === '+905334445566' && str_contains($job->message, 'Elif size 500,00 TL degerinde') && ! str_contains($job->message, $card->code));
    }

    public function test_a_chosen_day_sends_the_card_at_ten_in_the_morning_not_at_midnight(): void
    {
        Mail::fake();
        $this->buyGiftCard($this->giftFor(['send_date' => '2026-12-31']));
        $card = GiftCard::query()->sole();
        $this->assertSame('2026-12-31 10:00:00', $card->deliver_at->toDateTimeString());

        $this->travelTo('2026-12-31 00:05:00');
        app(GiftCardDelivery::class)->deliverDue();
        Mail::assertNotQueued(GiftCardReceived::class);

        $this->travelTo('2026-12-31 10:00:00');
        app(GiftCardDelivery::class)->deliverDue();
        Mail::assertQueued(GiftCardReceived::class, 1);
    }

    public function test_the_hour_of_the_send_day_is_the_panels(): void
    {
        Setting::put('automations.gift_card', ['enabled' => true, 'at' => '08:30']);

        $this->buyGiftCard($this->giftFor(['send_date' => '2026-12-31']));

        $this->assertSame('2026-12-31 08:30:00', GiftCard::query()->sole()->deliver_at->toDateTimeString());
    }

    /** @return array<string, array{0: array<string, string>, 1: string}> */
    public static function refusedGifts(): array
    {
        return [
            'no phone' => [['recipient_phone' => ''], 'recipient_phone'],
            'not a mobile number' => [['recipient_phone' => '0216 111 22 33'], 'recipient_phone'],
            'yesterday' => [['send_date' => '2026-12-16'], 'send_date'],
            'more than a year on' => [['send_date' => '2027-12-18'], 'send_date'],
        ];
    }

    /** @param  array<string, string>  $input */
    #[DataProvider('refusedGifts')]
    public function test_a_gift_card_form_with_a_wrong_field_is_refused(array $input, string $field): void
    {
        $product = Product::factory()->giftCard()->create(['status' => 'active', 'availability' => 'available', 'published_at' => now()->subMonth()]);
        ProductVariant::factory()->for($product)->create(['price' => 50000, 'stock' => null, 'is_default' => true]);

        $this->post(route('cart.add'), ['product' => (string) $product->id, 'amount' => '500', ...$this->giftFor($input)])->assertSessionHasErrors($field);
    }

    public function test_a_card_bought_for_myself_reaches_the_buyer(): void
    {
        Mail::fake();
        Queue::fake([SendSms::class]);

        $order = $this->buyGiftCard(['delivery' => 'self']);
        app(GiftCardDelivery::class)->deliverDue();

        $card = GiftCard::query()->sole();
        $this->assertSame('elif.demir@fevehan.com', $card->recipient_email);
        $this->assertSame('Elif Demir', $card->recipient_name);
        $this->assertSame($order->user_id, $card->user_id);
        $this->assertNotNull($card->delivered_at);
        $this->assertNull($card->recipient_phone);
        Mail::assertQueued(GiftCardReceived::class, fn (GiftCardReceived $mail): bool => $mail->hasTo('elif.demir@fevehan.com') && $mail->hasSubject('Hediye Kartınız Hazır'));
        Mail::assertNotQueued(GiftCardSent::class);
        $this->assertSame(0, NotificationLog::query()->where('channel', 'sms')->where('template', 'gift-card-received')->count());
    }

    /** @return array{Order, GiftCard} */
    private function orderThatBoughtACard(int $balance): array
    {
        $order = Order::factory()->create();
        $item = OrderItem::factory()->for($order)->create(['unit_price' => 50000]);
        Payment::factory()->for($order)->create(['status' => PaymentStatus::Paid, 'amount' => $order->grand_total, 'refunded_amount' => 0]);
        $card = GiftCard::factory()->create(['initial_amount' => 50000, 'balance' => $balance, 'order_item_id' => $item->id, 'is_active' => true]);

        return [$order, $card];
    }

    public function test_cancelling_the_order_closes_the_unused_card_it_bought(): void
    {
        [$order, $card] = $this->orderThatBoughtACard(50000);

        app(OrderStatusTransitions::class)->cancel($order, 'customer', 'Müşteri vazgeçti.');

        $this->assertFalse($card->fresh()->is_active);
    }

    public function test_a_card_already_spent_from_stays_open_and_the_team_is_told(): void
    {
        [$order, $card] = $this->orderThatBoughtACard(30000);

        app(OrderStatusTransitions::class)->cancel($order, 'customer', 'Müşteri vazgeçti.');

        $this->assertTrue($card->fresh()->is_active);
        $this->assertSame(30000, $card->fresh()->balance);
        $this->assertSame(1, $order->adminNotes()->where('body', 'like', '%'.$card->code.'%')->count());
    }
}
