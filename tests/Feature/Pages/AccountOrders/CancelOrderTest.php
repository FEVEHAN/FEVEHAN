<?php

namespace Tests\Feature\Pages\AccountOrders;

use App\Domain\Orders\DeliveryPlan;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductType;
use App\Events\OrderCancellationRequested;
use App\Events\OrderCancelled;
use App\Events\OrderUpdated;
use App\Models\EventTicket;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;

class CancelOrderTest extends AccountOrdersTestCase
{
    /**
     * Two candles of 1.000 TL and a diffuser of 500 TL, no delivery cost.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{Order, OrderItem, OrderItem}
     */
    private function orderOfThree(array $attributes = []): array
    {
        $order = Order::factory()->for($this->elif)->create(['subtotal' => 250000, 'shipping_total' => 0, 'grand_total' => 250000, ...$attributes]);
        $candles = OrderItem::factory()->for($order)->create(['quantity' => 2, 'unit_price' => 100000, 'line_total' => 200000]);
        $diffuser = OrderItem::factory()->for($order)->create(['quantity' => 1, 'unit_price' => 50000, 'line_total' => 50000]);

        return [$order, $candles, $diffuser];
    }

    /** @return array<string, mixed> */
    private function awaitingItsTransfer(): array
    {
        return ['status' => OrderStatus::PendingPayment, 'payment_status' => PaymentStatus::Pending, 'payment_method' => PaymentMethod::BankTransfer, 'paid_at' => null];
    }

    /** A paid order of one seat; the workshop starts then. */
    private function ticketOrder(string $startsAt): Order
    {
        $product = Product::factory()->ofType(ProductType::EventTicket)->create(['details' => ['tr' => ['event' => ['starts_at' => $startsAt, 'place' => 'Moda']], 'en' => []]]);
        $order = Order::factory()->for($this->elif)->create(['subtotal' => 90000, 'shipping_total' => 0, 'grand_total' => 90000]);
        $line = OrderItem::factory()->for($order)->create(['product_variant_id' => ProductVariant::factory()->for($product)->create(['price' => 90000])->id, 'unit_price' => 90000]);
        Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 90000]);
        EventTicket::factory()->create(['order_item_id' => $line->id, 'product_id' => $product->id]);

        return $order;
    }

    #[Test]
    public function the_cancel_page_preselects_every_line_and_says_where_the_money_goes(): void
    {
        $order = $this->order('ORD-2026-000321');
        $response = $this->actingAs($this->elif)->get(route('order-cancel', $order))->assertOk();

        $this->assertTitle($response, 'Siparişi İptal Et');
        $response
            ->assertSee('<span>ORD-2026-000321</span><span>Sipariş 16 Aralık 2026</span><span>Hazırlanıyor</span>', false)
            ->assertSee('Henüz Kargoya Verilmedi')
            ->assertSee('bugün 16:00’ya kadar')
            ->assertSee('id="cancel-form"', false)
            ->assertSee('name="items[]"', false)
            ->assertSee('id="cancel-reason"', false)
            ->assertSee('Paranız Hemen Döner')
            ->assertSee('Mastercard •••• 1881’e, iptal onaylanınca aynı gün.', false)
            ->assertSee('form="cancel-form"', false);

        $this->actingAs($this->elif)->get(route('en.order-cancel', $order))->assertOk()
            ->assertSee(__('Henüz Kargoya Verilmedi', [], 'en'));
    }

    #[Test]
    public function the_cancel_page_gives_the_day_the_parcel_leaves(): void
    {
        [$order] = $this->orderOfThree(['placed_at' => now(), 'carrier' => 'yurtici']);
        $order->forceFill(['shipping_method' => 'yurtici', 'delivery_date' => now()->addDays(14)->toDateString()])->save();
        $day = date_text(DeliveryPlan::dispatchOf($order), 'day');

        $this->actingAs($this->elif)->get(route('order-cancel', $order))->assertOk()->assertSee("tahminen {$day} 16:00’ya kadar");
        app()->setLocale('en');
        $this->get(route('order-cancel', $order))->assertOk()->assertSee('we expect that to be '.date_text(DeliveryPlan::dispatchOf($order), 'day').' at 16:00 (Istanbul time)');
    }

    #[Test]
    public function the_money_goes_to_your_card_when_the_provider_did_not_name_it_or_two_cards_paid(): void
    {
        [$order, $candles] = $this->orderOfThree();
        $own = Payment::factory()->for($order)->create(['provider' => 'paytr', 'amount' => 250000, 'card_brand' => null, 'card_last4' => null]);
        $sentence = 'Ödeme yaptığınız karta, iptal onaylanınca aynı gün.';

        $this->actingAs($this->elif)->get(route('order-cancel', $order))->assertOk()->assertSee('Paranız Hemen Döner')->assertSee($sentence);

        $own->update(['provider' => 'fake', 'card_brand' => 'Visa', 'card_last4' => '4242']);
        $this->get(route('order-cancel', $order))->assertSee('Visa •••• 4242’ye, iptal onaylanınca aynı gün.');

        Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 19000, 'card_brand' => 'Mastercard', 'card_last4' => '5454', 'added_variant_id' => $candles->product_variant_id]);
        $this->get(route('order-cancel', $order))->assertSee($sentence);
    }

    #[Test]
    public function an_order_being_prepared_sends_a_cancellation_request(): void
    {
        Event::fake([OrderCancellationRequested::class, OrderCancelled::class]);
        $order = $this->order('ORD-2026-000321');

        $this->actingAs($this->elif)
            ->post(route('order-cancel.store', $order), ['items' => $order->items()->pluck('id')->all(), 'reason' => 'changed_mind'])
            ->assertStatus(303)
            ->assertRedirect(route('order-detail', $order))
            ->assertSessionHas('status');

        Event::assertDispatched(OrderCancellationRequested::class, fn (OrderCancellationRequested $event): bool => $event->order->is($order) && $event->reason === 'Vazgeçtim');
        Event::assertNotDispatched(OrderCancelled::class);
        $this->assertSame(OrderStatus::Processing, $order->fresh()->status);
        $this->assertDatabaseHas('order_events', ['order_id' => $order->getKey(), 'status' => 'cancellation_requested']);
    }

    #[Test]
    public function an_order_awaiting_payment_is_cancelled_at_once_and_its_stock_comes_back(): void
    {
        Event::fake([OrderCancellationRequested::class, OrderCancelled::class]);
        $order = $this->order('ORD-2026-000301');
        $line = $order->items()->firstOrFail();
        $stock = ProductVariant::query()->whereKey($line->product_variant_id)->value('stock');

        $this->actingAs($this->elif)
            ->post(route('order-cancel.store', $order), ['items' => $order->items()->pluck('id')->all()])
            ->assertStatus(303)
            ->assertRedirect(route('order-detail', $order));

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertNotNull($order->cancelled_at);
        Event::assertDispatched(OrderCancelled::class, fn (OrderCancelled $event): bool => $event->order->is($order) && $event->reason === 'customer');
        Event::assertNotDispatched(OrderCancellationRequested::class);

        if ($stock !== null) {
            $this->assertSame($stock + $line->quantity, ProductVariant::query()->whereKey($line->product_variant_id)->value('stock'));
        }

        $this->actingAs($this->elif)->get(route('order-detail', $order))->assertOk()
            ->assertSee('id="os-title">İptal Edildi</h2>', false);
    }

    #[Test]
    public function a_shipped_order_cannot_be_cancelled(): void
    {
        Event::fake([OrderCancellationRequested::class, OrderCancelled::class]);
        $order = $this->order('ORD-2026-000318');

        $this->actingAs($this->elif)->get(route('order-cancel', $order))->assertOk()
            ->assertSee('Bu Sipariş İptal Edilemez')
            ->assertSee('Kargoya verilen siparişler iptal edilemez; teslimden sonra ücretsiz iade edilir.')
            ->assertDontSee('id="cancel-form"', false);

        $this->actingAs($this->elif)
            ->from(route('order-cancel', $order))
            ->post(route('order-cancel.store', $order), ['items' => $order->items()->pluck('id')->all()])
            ->assertRedirect(route('order-cancel', $order))
            ->assertSessionHasErrors('items');

        Event::assertNothingDispatched();
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
    }

    #[Test]
    public function a_part_of_an_unpaid_order_leaves_it_at_once_and_the_new_total_is_said(): void
    {
        Event::fake([OrderCancelled::class, OrderCancellationRequested::class, OrderUpdated::class]);
        [$order, $candles] = $this->orderOfThree($this->awaitingItsTransfer());

        $this->actingAs($this->elif)
            ->post(route('order-cancel.store', $order), ['items' => [$candles->id], 'quantities' => [$candles->id => 1], 'reason' => 'wrong_item'])
            ->assertRedirect(route('order-detail', $order))
            ->assertSessionHas('status', 'Seçtiğiniz ürünler siparişten çıkarıldı. Yeni toplam: '.money(150000).'.');

        $this->assertSame([OrderStatus::PendingPayment, 150000], [$order->refresh()->status, $order->grand_total]);
        $this->assertSame(1, $candles->refresh()->quantity);
        Event::assertDispatched(OrderUpdated::class);
        Event::assertNotDispatched(OrderCancelled::class);
    }

    #[Test]
    public function an_order_whose_card_payment_is_open_is_only_cancelled_whole(): void
    {
        Event::fake([OrderCancelled::class]);
        [$order, $candles, $diffuser] = $this->orderOfThree([...$this->awaitingItsTransfer(), 'payment_method' => PaymentMethod::Card]);
        Payment::factory()->for($order)->create(['provider' => 'fake', 'status' => PaymentStatus::Pending, 'amount' => 250000, 'paid_at' => null]);

        $this->actingAs($this->elif)
            ->post(route('order-cancel.store', $order), ['items' => [$diffuser->id]])
            ->assertSessionHasErrors(['items' => 'Kart ödemesi süren siparişten ürün çıkarılamaz. Ödemeyi tamamlayın ya da siparişin tamamını iptal edin.']);
        $this->assertSame(250000, $order->refresh()->grand_total);

        $this->actingAs($this->elif)->post(route('order-cancel.store', $order), ['items' => [$candles->id, $diffuser->id]])->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
    }

    #[Test]
    public function a_second_request_waits_for_the_answer_of_the_first(): void
    {
        Event::fake([OrderCancellationRequested::class]);
        [$order, $candles, $diffuser] = $this->orderOfThree();
        Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 250000]);

        $this->actingAs($this->elif)->post(route('order-cancel.store', $order), ['items' => [$diffuser->id], 'reason' => 'changed_mind'])->assertSessionHasNoErrors();

        $request = $order->events()->where('status', 'cancellation_requested')->sole();
        $this->assertSame(['units' => [$diffuser->id => 1], 'reason' => 'changed_mind'], $request->request);
        $this->assertStringEndsWith(' × 1 · Vazgeçtim', $request->translate('note', 'tr'));
        $this->assertStringEndsWith(' × 1 · I Changed My Mind', $request->translate('note', 'en'));

        $this->actingAs($this->elif)->get(route('order-cancel', $order))->assertOk()
            ->assertSee('İptal Talebiniz Atölyede')
            ->assertDontSee('id="cancel-form"', false);
        $this->actingAs($this->elif)->post(route('order-cancel.store', $order), ['items' => [$candles->id]])
            ->assertSessionHasErrors(['items' => 'Bu sipariş için iptal talebiniz atölyede; sonucu aynı gün e-postayla yazacağız.']);
        Event::assertDispatchedTimes(OrderCancellationRequested::class, 1);
    }

    #[Test]
    public function the_amounts_follow_the_chosen_units(): void
    {
        [$order, $candles] = $this->orderOfThree();
        Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 250000]);
        $this->actingAs($this->elif);

        $this->get(route('order-cancel', $order))->assertSeeInOrder(['id="cancel-summary"', '3 Ürün', 'İade Edilecek', money(250000)], false);
        $this->get(route('order-cancel', $order).'?'.http_build_query(['summary' => 1, 'items' => [$candles->id], 'quantities' => [$candles->id => 1]]))
            ->assertSeeInOrder(['id="cancel-summary"', '1 Ürün', 'İade Edilecek', money(100000), 'Visa •••• 4242’ye'], false)
            ->assertDontSee(money(250000));
        $this->get(route('order-cancel', $order).'?summary=1')
            ->assertSeeInOrder(['id="cancel-summary"', 'İade Edilecek', money(0), 'İptal etmek istediğiniz en az bir ürünü seçin.'], false);
    }

    #[Test]
    public function a_gift_card_spent_from_stays_in_the_order_and_its_line_says_why(): void
    {
        [$order, $candles, $diffuser] = $this->orderOfThree();
        $product = Product::factory()->ofType(ProductType::GiftCard)->create();
        $line = OrderItem::factory()->for($order)->create(['product_variant_id' => ProductVariant::factory()->for($product)->create(['price' => 50000])->id, 'unit_price' => 50000]);
        $order->update(['subtotal' => 300000, 'grand_total' => 300000]);
        Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 300000]);
        GiftCard::factory()->partlySpent(20000)->create(['order_item_id' => $line->id]);

        $page = $this->actingAs($this->elif)->get(route('order-cancel', $order))->assertOk()
            ->assertSee('Harcama yapılan hediye kartı iptal edilemez.')
            ->assertSeeInOrder(['id="cancel-summary"', 'İade Edilecek', money(250000)], false);

        $this->assertMatchesRegularExpression('/<input[^>]*value="'.$line->id.'"[^>]*disabled/', $page->getContent());
        $this->assertMatchesRegularExpression('/<input[^>]*value="'.$candles->id.'"[^>]*checked/', $page->getContent());
        $this->assertMatchesRegularExpression('/<input[^>]*value="'.$diffuser->id.'"[^>]*checked/', $page->getContent());
    }

    #[Test]
    public function a_ticket_is_cancelled_until_forty_eight_hours_before_the_event(): void
    {
        Event::fake([OrderCancellationRequested::class]);
        $inTime = $this->ticketOrder('2026-12-19 10:00');
        $late = $this->ticketOrder('2026-12-19 09:59');
        $this->actingAs($this->elif);

        $this->post(route('order-cancel.store', $inTime), ['items' => $inTime->items()->pluck('id')->all()])->assertSessionHasNoErrors();
        $this->assertNotNull($inTime->refresh()->cancellationRequest());

        $this->get(route('order-cancel', $late))->assertOk()->assertSee('etkinliğine 48 saatten az kalan bilet iptal edilemez')->assertDontSee('id="cancel-form"', false);
        $this->post(route('order-cancel.store', $late), ['items' => $late->items()->pluck('id')->all()])->assertSessionHasErrors('items');
        $this->assertNull($late->refresh()->cancellationRequest());
    }

    #[Test]
    public function the_cancel_form_needs_a_line(): void
    {
        $order = $this->order('ORD-2026-000321');

        $this->actingAs($this->elif)
            ->from(route('order-cancel', $order))
            ->post(route('order-cancel.store', $order), ['items' => []])
            ->assertSessionHasErrors('items');
    }
}
