<?php

namespace Tests\Feature\Automations;

use App\Events\AccountRegistered;
use App\Events\CheckoutStarted;
use App\Events\DeliveryFailed;
use App\Events\GiftCardResent;
use App\Events\OrderCancellationRequested;
use App\Events\OrderCancelled;
use App\Events\OrderDelivered;
use App\Events\OrderPlaced;
use App\Events\OrderShipped;
use App\Events\OutForDelivery;
use App\Events\ReturnApproved;
use App\Events\ReturnCodeRenewed;
use App\Events\ShipmentDelayed;
use App\Events\StockReplenished;
use App\Mail\BackInStock;
use App\Mail\CancelRequestReceived;
use App\Mail\DeliveryFailed as DeliveryFailedMail;
use App\Mail\GiftCardReceived;
use App\Mail\GiftOrderShipped;
use App\Mail\OrderCancelled as OrderCancelledMail;
use App\Mail\OrderConfirmation;
use App\Mail\OutForDelivery as OutForDeliveryMail;
use App\Mail\PartialShipment;
use App\Mail\ReturnLabel;
use App\Mail\Shipped;
use App\Mail\ShippingDelayed;
use App\Mail\TransferCancelled;
use App\Mail\TransferInstructions;
use App\Mail\VerifyEmail;
use App\Mail\Welcome;
use App\Models\Cart;
use App\Models\GiftCard;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Reminder;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Models\StockAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ListenersTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('tr');
        $this->travelTo('2026-12-18 11:00:00');
        Mail::fake();
    }

    public function test_a_card_order_gets_its_confirmation_once(): void
    {
        $order = Order::factory()->create();

        OrderPlaced::dispatch($order);
        OrderPlaced::dispatch($order);

        Mail::assertQueued(OrderConfirmation::class, 1);
        Mail::assertNotQueued(TransferInstructions::class);
        $this->assertTrue(NotificationLog::query()->where('event_key', 'order-confirmation:'.$order->number)->exists());
    }

    public function test_a_resent_gift_card_reaches_the_recipient_again(): void
    {
        $card = GiftCard::factory()->create(['recipient_email' => 'deniz@fevehan.com', 'deliver_at' => null, 'delivered_at' => now()->subDay(), 'is_active' => true]);

        GiftCardResent::dispatch($card);
        $this->travel(1)->seconds();
        GiftCardResent::dispatch($card);

        Mail::assertQueued(GiftCardReceived::class, 2);
        Mail::assertQueued(GiftCardReceived::class, fn (GiftCardReceived $mail): bool => $mail->hasTo('deniz@fevehan.com'));
    }

    public function test_a_bank_transfer_order_gets_the_transfer_instructions(): void
    {
        $order = Order::factory()->pendingPayment()->create();

        OrderPlaced::dispatch($order);

        Mail::assertQueued(TransferInstructions::class, fn (TransferInstructions $mail): bool => $mail->order->is($order));
        Mail::assertNotQueued(OrderConfirmation::class);
    }

    public function test_an_order_stops_the_abandoned_cart_sequence(): void
    {
        $user = User::factory()->create();
        $cart = Cart::factory()->forCustomer($user)->create();
        $cart->forceFill(['checkout_started_at' => now()->subHour()])->save();
        $order = Order::factory()->create(['user_id' => $user->id, 'email' => $user->email]);

        OrderPlaced::dispatch($order);

        $this->assertNull($cart->fresh()->checkout_started_at);
    }

    public function test_starting_checkout_starts_the_sequence(): void
    {
        $cart = Cart::factory()->create();

        CheckoutStarted::dispatch($cart);

        $this->assertNotNull($cart->fresh()->checkout_started_at);
    }

    public function test_a_shipped_order_gets_the_shipped_email(): void
    {
        $shipment = Shipment::factory()->create();

        OrderShipped::dispatch($shipment->order, $shipment);

        Mail::assertQueued(Shipped::class);
        Mail::assertNotQueued(PartialShipment::class);
    }

    public function test_the_carrier_events_carry_their_details_into_the_emails(): void
    {
        $order = Order::factory()->shipped()->create();
        $from = now()->setTime(13, 0);

        DeliveryFailed::dispatch($order, 'Moda Şubesi', 'Moda Cad. No.: 45, Kadıköy', now()->addWeek());
        OutForDelivery::dispatch($order, $from, $from->copy()->addHours(4));
        ShipmentDelayed::dispatch($order, now()->addDays(2), now()->addDays(4));

        Mail::assertQueued(DeliveryFailedMail::class, fn (DeliveryFailedMail $mail): bool => $mail->branchAddress === 'Moda Cad. No.: 45, Kadıköy' && $mail->pickupBy !== null);
        Mail::assertQueued(OutForDeliveryMail::class, fn (OutForDeliveryMail $mail): bool => $mail->windowFrom?->equalTo($from) && $mail->windowTo !== null);
        Mail::assertQueued(ShippingDelayed::class, fn (ShippingDelayed $mail): bool => $mail->expectedTo !== null);
    }

    public function test_a_partial_cancellation_request_lists_only_its_lines(): void
    {
        $order = Order::factory()->create();
        $asked = OrderItem::factory()->for($order)->create();
        OrderItem::factory()->for($order)->create();

        OrderCancellationRequested::dispatch($order, null, [$asked->id => 1]);

        Mail::assertQueued(CancelRequestReceived::class, fn (CancelRequestReceived $mail): bool => $mail->units === [$asked->id => 1]);
    }

    public function test_a_parcel_with_lines_still_to_come_is_a_partial_shipment(): void
    {
        $order = Order::factory()->shipped()->create();
        $sent = OrderItem::factory()->for($order)->create();
        OrderItem::factory()->for($order)->create();
        $shipment = Shipment::factory()->for($order)->create();
        $shipment->forceFill(['items' => json_encode([['order_item_id' => $sent->id, 'quantity' => 1]])])->save();

        OrderShipped::dispatch($order, $shipment->fresh(), true);

        Mail::assertQueued(PartialShipment::class, fn (PartialShipment $mail): bool => $mail->shippedItemIds === [$sent->id]);
        Mail::assertNotQueued(Shipped::class);
    }

    public function test_a_gift_order_tells_the_recipient_too(): void
    {
        $order = Order::factory()->shipped()->create(['gift_receipt_email' => 'alici@fevehan.com']);
        $shipment = Shipment::factory()->for($order)->create();

        OrderShipped::dispatch($order, $shipment);

        Mail::assertQueued(GiftOrderShipped::class, fn (GiftOrderShipped $mail): bool => $mail->hasTo('alici@fevehan.com'));
        Mail::assertQueued(Shipped::class);
    }

    public function test_a_store_cancellation_and_an_expired_transfer_use_their_own_emails(): void
    {
        $cancelled = Order::factory()->cancelled()->create();
        $expired = Order::factory()->pendingPayment()->create();

        OrderCancelled::dispatch($cancelled);
        OrderCancelled::dispatch($expired, 'transfer_expired');

        Mail::assertQueued(OrderCancelledMail::class, fn (OrderCancelledMail $mail): bool => $mail->order->is($cancelled));
        Mail::assertQueued(TransferCancelled::class, fn (TransferCancelled $mail): bool => $mail->order->is($expired));
    }

    public function test_a_renewed_return_code_is_mailed_beside_the_first_one(): void
    {
        $return = ReturnRequest::factory()->create(['return_code' => 'YK-11 111 111', 'return_code_expires_at' => '2026-12-17']);

        ReturnApproved::dispatch($return);
        $return->update(['return_code' => 'YK-22 222 222', 'return_code_expires_at' => '2026-12-25']);
        ReturnCodeRenewed::dispatch($return);

        Mail::assertQueued(ReturnLabel::class, 2);
        Mail::assertQueued(ReturnLabel::class, fn (ReturnLabel $mail): bool => $mail->renewed && $mail->returnRequest->return_code === 'YK-22 222 222');
    }

    public function test_a_delivered_candle_sets_a_refill_reminder(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->withDefaultVariant()->create();
        $order = Order::factory()->delivered(0)->create(['user_id' => $user->id]);
        OrderItem::factory()->for($order)->create(['product_variant_id' => $product->variants->first()->id]);

        OrderDelivered::dispatch($order);

        $reminder = Reminder::query()->where('user_id', $user->id)->where('product_id', $product->id)->first();
        $this->assertNotNull($reminder);
        $this->assertSame('refill', $reminder->kind);
        $this->assertTrue($reminder->remind_on->isAfter(now()->addDays(30)));
    }

    public function test_a_new_account_gets_the_welcome_and_the_verification_link(): void
    {
        $user = User::factory()->unverified()->create();

        AccountRegistered::dispatch($user);

        Mail::assertQueued(Welcome::class);
        Mail::assertQueued(VerifyEmail::class);
    }

    public function test_replenished_stock_alerts_the_first_wave_only(): void
    {
        $product = Product::factory()->withDefaultVariant(stock: 2)->create();
        $variant = $product->variants->first();
        StockAlert::factory()->count(3)->create(['product_id' => $product->id, 'product_variant_id' => $variant->id]);

        StockReplenished::dispatch($variant);

        Mail::assertQueued(BackInStock::class, 2);
        $this->assertSame(1, StockAlert::query()->whereNull('notified_at')->count());
    }
}
