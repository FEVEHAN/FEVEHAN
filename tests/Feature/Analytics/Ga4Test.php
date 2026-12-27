<?php

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\Ga4;
use App\Domain\Cart\CartLine;
use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Ga4Test extends TestCase
{
    use RefreshDatabase;

    private function order(array $attributes = []): Order
    {
        $order = Order::factory()->create($attributes + ['payment_method' => 'bank_transfer', 'grand_total' => 125000, 'subtotal' => 125000, 'discount_total' => 0, 'shipping_total' => 0]);
        OrderItem::factory()->for($order)->create(['unit_price' => 125000, 'quantity' => 1, 'line_total' => 125000]);

        return $order;
    }

    /**
     * A paid card order of a consenting customer: two candles of 1.000 TL
     * and a diffuser of 500 TL, a 10 % coupon, 79,90 TL delivery.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{Order, OrderItem, OrderItem}
     */
    private function cardOrder(array $attributes = []): array
    {
        config(['shop.ga4' => 'G-TEST123', 'shop.ga4_api_secret' => 'x']);
        $order = Order::factory()->create([
            'payment_method' => 'card', 'ga_client_id' => '1234567890.1700000000',
            'subtotal' => 250000, 'discount_total' => 25000, 'shipping_total' => 7990, 'grand_total' => 232990, ...$attributes,
        ]);
        $candles = OrderItem::factory()->for($order)->create(['sku' => 'MUM', 'quantity' => 2, 'unit_price' => 100000, 'line_total' => 200000]);
        $diffuser = OrderItem::factory()->for($order)->create(['sku' => 'COK', 'quantity' => 1, 'unit_price' => 50000, 'line_total' => 50000]);

        if ($order->paid_at !== null) {
            Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => $order->grand_total]);
        }

        return [$order, $candles, $diffuser];
    }

    /** The refund events sent so far: transaction, value, and units by SKU. @return list<array{string, float, array<string, int>}> */
    private function sentRefunds(): array
    {
        return collect(Http::recorded())
            ->flatMap(fn (array $sent): array => $sent[0]['events'])
            ->where('name', 'refund')
            ->map(fn (array $event): array => [
                $event['params']['transaction_id'], (float) $event['params']['value'],
                array_column($event['params']['items'] ?? [], 'quantity', 'item_id'),
            ])
            ->values()
            ->all();
    }

    public function test_client_ids_are_checked(): void
    {
        $this->assertSame('1234567890.1700000000', Ga4::validClientId('1234567890.1700000000'));
        $this->assertNull(Ga4::validClientId('abc'));
        $this->assertNull(Ga4::validClientId(null));
    }

    public function test_a_paid_transfer_of_a_consenting_customer_is_sent_once(): void
    {
        Http::fake();
        config(['shop.ga4' => 'G-TEST123', 'shop.ga4_api_secret' => 'x']);
        $order = $this->order(['ga_client_id' => '1234567890.1700000000']);

        event(new OrderPaid($order));
        event(new OrderPaid($order->refresh()));

        Http::assertSentCount(1);
        Http::assertSent(function ($request): bool {
            $event = $request['events'][0];

            return str_starts_with($request->url(), Ga4::ENDPOINT)
                && $request['client_id'] === '1234567890.1700000000'
                && $event['name'] === 'purchase'
                && $event['params']['value'] === 1250.0
                && $event['params']['currency'] === 'TRY';
        });
    }

    public function test_without_consent_or_a_secret_nothing_is_sent(): void
    {
        Http::fake();
        config(['shop.ga4' => 'G-TEST123', 'shop.ga4_api_secret' => 'x']);
        event(new OrderPaid($this->order()));

        config(['shop.ga4_api_secret' => null]);
        event(new OrderPaid($this->order(['ga_client_id' => '1234567890.1700000000'])));

        Http::assertNothingSent();
    }

    public function test_a_purchase_value_is_the_products_with_shipping_tax_and_coupon_apart(): void
    {
        $order = $this->order(['subtotal' => 100000, 'discount_total' => 10000, 'shipping_total' => 5000, 'tax_total' => 15000, 'coupon_code' => 'HOSGELDIN', 'grand_total' => 95000]);

        $params = Ga4::purchaseEvent($order)['params'];

        $this->assertSame(900.0, $params['value']);
        $this->assertSame(50.0, $params['shipping']);
        $this->assertSame(150.0, $params['tax']);
        $this->assertSame('HOSGELDIN', $params['coupon']);
        $this->assertSame($order->number, $params['transaction_id']);
    }

    public function test_a_product_added_to_the_order_is_a_purchase_of_its_own(): void
    {
        $order = $this->order(['subtotal' => 144000, 'grand_total' => 144000, 'tax_total' => 24000]);
        OrderItem::factory()->for($order)->create(['sku' => 'AKS-FM', 'unit_price' => 19000, 'line_total' => 19000, 'options' => ['add_on' => true]]);

        [$first, $added] = array_column(Ga4::purchaseEvents($order->fresh()), 'params');

        $this->assertSame([$order->number, 1250.0, 1], [$first['transaction_id'], $first['value'], count($first['items'])]);
        $this->assertSame(Ga4::money(125000 - intdiv(125000 * 100, 120)), $first['tax']);
        $this->assertSame([$order->number.'-EK', 190.0, 'AKS-FM'], [$added['transaction_id'], $added['value'], $added['items'][0]['item_id']]);
        $this->assertSame([$order->number], array_column(array_column(Ga4::purchaseEvents($this->order()->setAttribute('number', $order->number)), 'params'), 'transaction_id'));
    }

    public function test_a_return_is_a_refund_of_the_purchase_each_line_belongs_to(): void
    {
        Http::fake();
        config(['shop.ga4' => 'G-TEST123', 'shop.ga4_api_secret' => 'x']);
        $order = $this->order(['payment_method' => 'card', 'ga_client_id' => '1234567890.1700000000', 'subtotal' => 144000, 'grand_total' => 144000]);
        $added = OrderItem::factory()->for($order)->create(['unit_price' => 19000, 'line_total' => 19000, 'options' => ['add_on' => true]]);
        $return = ReturnRequest::factory()->for($order)->create(['refund_amount' => 144000]);

        foreach ([$order->items()->first(), $added] as $item) {
            ReturnItem::factory()->for($return)->create(['order_item_id' => $item->id, 'quantity' => 1]);
        }

        $this->assertTrue(app(Ga4::class)->refund($return->fresh()));

        Http::assertSent(fn ($request): bool => array_map(fn (array $event): array => [$event['name'], $event['params']['transaction_id'], (float) $event['params']['value']], $request['events'])
            === [['refund', $order->number, 1250.0], ['refund', $order->number.'-EK', 190.0]]);
    }

    public function test_what_the_team_keeps_of_a_return_stays_in_the_sales_and_the_delivery_is_not_counted(): void
    {
        Http::fake();
        [$order, $candles, $diffuser] = $this->cardOrder(['status' => OrderStatus::Delivered]);
        $return = ReturnRequest::factory()->for($order)->create(['refund_amount' => 222990]);

        foreach ([[$candles, 2], [$diffuser, 1]] as [$item, $units]) {
            ReturnItem::factory()->for($return)->create(['order_item_id' => $item->id, 'quantity' => $units]);
        }

        $this->assertTrue(app(Ga4::class)->refund($return->fresh()));

        $this->assertSame([[$order->number, 2150.0, ['MUM' => 2, 'COK' => 1]]], $this->sentRefunds());
    }

    public function test_a_cancelled_order_takes_back_what_its_purchase_counted(): void
    {
        Http::fake();
        [$order] = $this->cardOrder(['status' => OrderStatus::Processing]);

        app(OrderStatusTransitions::class)->cancel($order, 'customer', 'Vazgeçtim');

        $this->assertSame(2250.0, Ga4::purchaseEvent($order->refresh())['params']['value']);
        $this->assertSame([[$order->number, 2250.0, ['MUM' => 2, 'COK' => 1]]], $this->sentRefunds());
    }

    public function test_only_an_order_whose_purchase_was_reported_is_taken_back(): void
    {
        Http::fake();
        $unpaid = ['status' => OrderStatus::Processing, 'payment_status' => PaymentStatus::Pending, 'paid_at' => null];
        [$transfer] = $this->cardOrder(['payment_method' => 'bank_transfer', ...$unpaid]);
        [$noConsent] = $this->cardOrder(['ga_client_id' => null]);
        [$atTheDoor] = $this->cardOrder(['payment_method' => 'cash_on_delivery', ...$unpaid]);

        foreach ([$transfer, $noConsent, $atTheDoor] as $order) {
            app(OrderStatusTransitions::class)->cancel($order, 'customer', 'Vazgeçtim');
        }

        $this->assertSame([[$atTheDoor->number, 2250.0, ['MUM' => 2, 'COK' => 1]]], $this->sentRefunds());
    }

    public function test_a_cancelled_part_and_then_the_rest_add_up_to_the_purchase(): void
    {
        Http::fake();
        [$order, $candles, $diffuser] = $this->cardOrder(['status' => OrderStatus::Processing]);
        $transitions = app(OrderStatusTransitions::class);

        $transitions->cancelLines($order, [$candles->id => 1, $diffuser->id => 1], 'Vazgeçtim');
        $transitions->cancel($order->refresh(), 'customer', 'Vazgeçtim');

        $this->assertSame([
            [$order->number, 1350.0, ['MUM' => 1, 'COK' => 1]],
            [$order->number, 900.0, ['MUM' => 1]],
        ], $this->sentRefunds());
    }

    public function test_money_given_back_by_hand_is_not_counted_again_when_the_order_is_cancelled(): void
    {
        Http::fake();
        [$order] = $this->cardOrder(['status' => OrderStatus::Processing]);
        $transitions = app(OrderStatusTransitions::class);

        $transitions->refund($order, 25000, 'Geciken teslimat');
        $transitions->cancel($order->refresh(), 'customer', 'Vazgeçtim');

        $this->assertSame([
            [$order->number, 250.0, []],
            [$order->number, 2000.0, ['MUM' => 2, 'COK' => 1]],
        ], $this->sentRefunds());
    }

    public function test_a_cart_line_is_named_as_the_purchase_names_it_whatever_the_pages_language(): void
    {
        $product = Product::factory()->create(['name' => ['tr' => 'Kuru Gül', 'en' => 'Dried Rose']]);
        $variant = ProductVariant::factory()->for($product)->create(['sku' => 'MUM-KG-220']);
        $line = fn (): CartLine => new CartLine(
            id: 1, productId: $product->id, variantId: $variant->id, name: (string) $product->name, url: null, variantLabel: (string) $variant->label,
            quantity: 2, unitPrice: 125000, compareAtPrice: null, stock: null, addedPrice: null, onSale: false, giftWrap: false, isGiftCard: false,
            isPersonalized: false, subscriptionInterval: null, shape: null, tone: null, image: null, product: $product, variant: $variant,
        );

        $turkish = Ga4::line($line());
        $english = Locales::in('en', fn (): array => Ga4::line($line()));

        $this->assertSame(['item_id' => 'MUM-KG-220', 'item_name' => 'Kuru Gül', 'item_variant' => 'Orta · 220 g', 'price' => 1250.0, 'quantity' => 2], $turkish);
        $this->assertSame($turkish, $english);
        $this->assertSame('Kuru Gül', Locales::in('en', fn (): array => Ga4::item($product->load('variants')))['item_name']);
    }

    public function test_events_left_by_a_redirect_ride_on_the_next_page(): void
    {
        $this->withoutVite();
        config(['shop.ga4' => 'G-TEST123']);

        Ga4::flash('generate_lead', ['lead_source' => 'wholesale']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('"name":"generate_lead"', false)
            ->assertSee('"lead_source":"wholesale"', false);

    }

    public function test_the_consent_default_names_every_mode_field_and_the_page_gives_the_user_only_a_hash(): void
    {
        $this->withoutVite();
        config(['shop.ga4' => 'G-TEST123']);

        $this->get(route('home'))
            ->assertSee('ad_user_data:\'denied\'', false)
            ->assertSee('personalization_storage:\'denied\'', false)
            ->assertSee('functionality_storage:\'granted\'', false)
            ->assertDontSee('name="ga4-user"', false);

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('home'))
            ->assertSee('name="ga4-user"', false)
            ->assertDontSee($user->email, false);
    }

    public function test_the_head_asks_consent_first_and_the_events_wait_for_a_measurement_id(): void
    {
        $this->withoutVite();
        $this->get(route('home'))->assertOk()->assertDontSee('name="ga4"', false);

        config(['shop.ga4' => 'G-TEST123']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<meta name="ga4" content="G-TEST123">', false)
            ->assertSee("gtag('consent','default',{analytics_storage:'denied'", false);
    }
}
