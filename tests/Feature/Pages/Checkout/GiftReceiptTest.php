<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Orders\OrderStatusTransitions;
use App\Events\OrderPaid;
use App\Mail\GiftOrderShipped;
use App\Models\GiftReceipt;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * The digital gift receipt (decision 0073): the order asks for it at
 * checkout; once the money is in, the receipt is opened with the order's
 * lines and no price, its link goes to the recipient with "Hediye Yolda",
 * and the recipient changes or returns the gift from its page.
 */
class GiftReceiptTest extends CheckoutTestCase
{
    private const RECIPIENT = 'deniz.aksoy@fevehan.com';

    /** @param  array<string, mixed>  $form */
    private function placeOrder(array $form = []): Order
    {
        $this->addToCart($this->variant(), 2);
        $this->post(route('checkout.store'), $this->guestForm([
            'gift_wrap' => '1',
            'gift_message' => 'Yeni evin hayırlı olsun!',
            'gift_receipt_email' => self::RECIPIENT,
            ...$form,
        ]))->assertStatus(303);

        return Order::query()->with('items')->firstOrFail();
    }

    private function paidOrder(): Order
    {
        $order = $this->placeOrder();

        return app(OrderStatusTransitions::class)->markPaid($order, User::factory()->create());
    }

    public function test_a_transfer_order_gets_its_receipt_when_it_is_paid_and_only_one(): void
    {
        $order = $this->placeOrder();
        $this->assertSame(0, GiftReceipt::query()->count());

        $order = app(OrderStatusTransitions::class)->markPaid($order, User::factory()->create());
        OrderPaid::dispatch($order);

        $receipt = GiftReceipt::query()->sole();
        $this->assertTrue($receipt->order->is($order));
        $this->assertMatchesRegularExpression('/^HF-2026-\d{6}$/', $receipt->number);
        $this->assertSame('Elif', $receipt->recipient_name);
        $this->assertSame('Elif', $receipt->sender_name);
        $this->assertSame('Yeni evin hayırlı olsun!', $receipt->message);
        $this->assertSame([['order_item_id' => $order->items->first()->id, 'quantity' => 2]], collect($receipt->items)->map(fn (array $line): array => [
            'order_item_id' => $line['order_item_id'], 'quantity' => $line['quantity'],
        ])->all());
        $this->assertTrue($receipt->isValid());
    }

    public function test_cash_on_delivery_gets_its_receipt_when_the_order_is_placed(): void
    {
        $this->addToCart($this->variant(price: 50000));
        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'cash_on_delivery', 'gift_receipt_email' => self::RECIPIENT]))->assertStatus(303);

        $this->assertSame(1, GiftReceipt::query()->count());
    }

    public function test_a_card_order_gets_its_receipt_when_the_bank_approves(): void
    {
        $this->placeOrder(['payment_method' => 'card']);
        $this->assertSame(0, GiftReceipt::query()->count());

        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', (string) $this->get(route('payment-3ds'))->getContent(), $matches, PREG_SET_ORDER);
        $fields = collect($matches)->mapWithKeys(fn (array $match): array => [$match[1] => html_entity_decode($match[2])])->except('_token')->all();
        $this->post(route('payment.callback', ['provider' => 'fake']), $fields)->assertStatus(303);

        $this->assertSame(1, GiftReceipt::query()->count());
    }

    public function test_an_order_that_did_not_ask_for_a_receipt_has_none(): void
    {
        $order = $this->placeOrder(['gift_receipt_email' => '']);

        app(OrderStatusTransitions::class)->markPaid($order, User::factory()->create());

        $this->assertSame(0, GiftReceipt::query()->count());
    }

    public function test_the_recipient_gets_the_receipt_link_with_the_shipping_email(): void
    {
        Mail::fake();
        $order = $this->paidOrder();

        app(OrderStatusTransitions::class)->ship($order, 'yurtici', '123456789012');

        $receipt = GiftReceipt::query()->sole();
        Mail::assertQueued(GiftOrderShipped::class, function (GiftOrderShipped $mail) use ($receipt): bool {
            $mail->assertSeeInHtml(e($receipt->viewUrl()), false)->assertDontSeeInHtml('TL');

            return $mail->hasTo(self::RECIPIENT);
        });
    }

    public function test_the_shipping_email_has_no_receipt_link_without_a_receipt(): void
    {
        $order = Order::factory()->shipped()->create(['gift_receipt_email' => self::RECIPIENT]);

        (new GiftOrderShipped($order, self::RECIPIENT))->assertDontSeeInHtml('Hediye Fişini Aç');
    }

    public function test_the_receipt_runs_from_delivery_for_the_exchange_days(): void
    {
        $transitions = app(OrderStatusTransitions::class);
        $order = $this->paidOrder();
        $transitions->ship($order, 'yurtici', '123456789012');

        $this->travelTo('2026-12-28 15:00:00');
        $transitions->deliver($order->fresh());

        $this->assertSame('2027-01-11', GiftReceipt::query()->sole()->expires_at->toDateString());
    }

    public function test_the_recipient_opens_the_receipt_and_returns_the_gift_from_it(): void
    {
        Mail::fake();
        $transitions = app(OrderStatusTransitions::class);
        $order = $this->paidOrder();
        $transitions->ship($order, 'yurtici', '123456789012');
        $transitions->deliver($order->fresh());
        $receipt = GiftReceipt::query()->sole();
        $item = $order->items->first();
        auth()->logout();

        $this->get($receipt->viewUrl('tr'))->assertOk()
            ->assertSee($receipt->number)
            ->assertSee($item->name)
            ->assertSee('Yeni evin hayırlı olsun!')
            ->assertDontSee(money((int) $item->unit_price));

        $this->get(route('gift-return', ['mode' => 'credit']))->assertOk();
        $this->post(route('gift-return.store'), [
            'mode' => 'credit',
            'items' => [$item->id],
            'quantities' => [$item->id => 2],
            'name' => 'Deniz Aksoy',
            'email' => self::RECIPIENT,
        ])->assertRedirect(route('gift-return'));

        $return = ReturnRequest::query()->sole();
        $this->assertSame($receipt->id, $return->gift_receipt_id);
        $this->assertSame('store_credit', $return->refund_to);
        $this->assertSame(self::RECIPIENT, $return->contact_email);
        $this->assertNotNull($receipt->fresh()->used_at);
    }
}
