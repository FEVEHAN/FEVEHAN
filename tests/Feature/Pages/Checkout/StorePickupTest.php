<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Settings\ShopSettings;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Events\OrderReadyForPickup;
use App\Mail\StorePickupReady;
use App\Models\Address;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Pages\HasSampleShops;

/**
 * Mağazadan Teslim (StorePickup) from the checkout to the hand-over, and
 * the provinces no carrier goes to (shop.closed_cities).
 */
class StorePickupTest extends CheckoutTestCase
{
    use HasSampleShops;

    private const SHOP = 'istanbul-moda-konsept-magaza';

    protected function setUp(): void
    {
        parent::setUp();

        $this->putSampleShops();
    }

    public function test_the_choice_is_hidden_until_a_shop_hands_orders_over(): void
    {
        $this->addToCart($this->variant());

        $this->get(route('checkout'))->assertOk()->assertDontSee('Mağazadan Teslim');
        $this->order()->assertSessionHasErrors('shipping_method');

        $this->openShop();

        $this->get(route('checkout'))
            ->assertOk()
            ->assertSee('Yarın, 18 Aralık’ta hazır')
            ->assertSee('value="'.self::SHOP.'"', false)
            ->assertSee('Moda Konsept Mağaza · İstanbul')
            ->assertDontSee('Nişantaşı Ev Dekorasyon');
    }

    public function test_a_shop_order_has_no_shipping_fee_and_keeps_its_shop(): void
    {
        $this->openShop();
        $this->addToCart($this->variant(price: 20000));

        $this->order()->assertSessionHasNoErrors();
        $order = Order::query()->latest('id')->firstOrFail();

        $this->assertSame(0, $order->shipping_total);
        $this->assertSame('store', $order->carrier);
        $this->assertSame(self::SHOP, $order->getAttribute('pickup_point'));
        $this->assertSame('2026-12-18', $order->estimated_delivery_from->toDateString());
        $this->get(route('order-confirmation', $order))->assertOk()->assertSee('Teslim Alacağınız Mağaza')->assertSee('Moda Konsept Mağaza');
    }

    public function test_a_shop_must_be_chosen_and_cash_on_delivery_is_refused(): void
    {
        $this->openShop();
        $this->addToCart($this->variant());

        $this->order(['pickup_store' => 'ankara-kavaklidere-hediyelik'])->assertSessionHasErrors(['pickup_store' => 'Listeden bir mağaza seçin.']);
        $this->order(['payment_method' => 'cash_on_delivery'])
            ->assertSessionHasErrors(['payment_method' => 'Mağazadan teslimde kapıda ödeme yapılamaz. Kartla ya da havaleyle ödeyin.']);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_ready_order_waits_with_a_code_and_is_handed_over(): void
    {
        $this->openShop();
        $order = $this->shopOrder();
        Event::fake([OrderReadyForPickup::class]);
        $flow = app(OrderStatusTransitions::class);

        $this->assertFalse($flow->canShip($order));
        $shipment = $flow->readyForPickup($order);
        $order->refresh();

        Event::assertDispatched(OrderReadyForPickup::class);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{6}$/', $shipment->tracking_number);
        $this->assertSame('Mağazada Hazır', $order->status_label);
        $this->assertFalse($flow->canReportCarrier($order));

        $this->actingAs($order->user)->get(route('order-detail', $order))
            ->assertOk()
            ->assertSee($shipment->tracking_number)
            ->assertSee('Teslim Alacağınız Mağaza')
            ->assertDontSee('Kurye çıkınca');

        $flow->deliver($order);
        $this->assertSame(OrderStatus::Delivered, $order->refresh()->status);
    }

    public function test_an_uncollected_order_can_be_cancelled_and_refunded(): void
    {
        $this->openShop();
        $order = $this->shopOrder();
        $flow = app(OrderStatusTransitions::class);
        $flow->readyForPickup($order);

        $flow->cancel($order->refresh(), 'store', 'Teslim alınmadı.');

        $this->assertSame(PaymentStatus::Refunded, $order->refresh()->payment_status);
        $this->assertSame(ShipmentStatus::Returned, $order->shipments()->first()->status);
    }

    public function test_an_order_sent_by_carrier_cannot_be_marked_ready_at_a_shop(): void
    {
        $this->expectException(DomainException::class);

        app(OrderStatusTransitions::class)->readyForPickup(Order::factory()->create(['status' => OrderStatus::Processing]));
    }

    public function test_the_mail_names_the_shop_the_code_and_the_last_day(): void
    {
        Mail::fake();
        $this->openShop();
        $order = $this->shopOrder();
        $shipment = app(OrderStatusTransitions::class)->readyForPickup($order);

        Mail::assertQueued(StorePickupReady::class);
        $html = (new StorePickupReady($order->refresh(), $shipment))->render();

        $this->assertStringContainsString('Moda Konsept Mağaza', $html);
        $this->assertStringContainsString($shipment->tracking_number, $html);
        $this->assertStringContainsString('24 Aralık 2026', $html);
    }

    public function test_a_closed_province_is_shown_closed_and_refused(): void
    {
        Setting::put(ShopSettings::SHIPPING, ['closed_cities' => [34]]);
        ShopSettings::apply();
        $this->addToCart($this->variant());

        $this->get(route('checkout'))->assertOk()->assertSee('İstanbul (teslimat yok)');
        $this->order(['shipping_method' => 'yurtici', 'pickup_store' => null])
            ->assertSessionHasErrors(['shipping.city_id' => 'Bu ile şu an teslimat yapamıyoruz. Başka bir adres seçin.']);

        $this->openShop();
        $this->order()->assertSessionHasNoErrors();
    }

    public function test_a_saved_address_in_a_closed_province_is_explained_and_refused(): void
    {
        Setting::put(ShopSettings::SHIPPING, ['closed_cities' => [34]]);
        ShopSettings::apply();
        $user = User::factory()->create();
        $address = Address::factory()->for($user)->create(['city_id' => 34, 'district_id' => 1421, 'place_id' => 40512]);
        $this->actingAs($user);
        $this->addToCart($this->variant());

        $this->get(route('checkout'))->assertOk()->assertSee('İstanbul İline Şu An Teslimat Yapamıyoruz');
        $this->order(['shipping_method' => 'yurtici', 'pickup_store' => null, 'shipping_address_id' => (string) $address->id])
            ->assertSessionHasErrors(['shipping_address_id' => 'Bu ile şu an teslimat yapamıyoruz. Başka bir adres seçin.']);
    }

    private function openShop(): void
    {
        $cities = $this->sampleShops();
        $cities[0]['shops'][0]['pickup'] = true;
        Setting::put('stockists', $cities);
    }

    /** @param array<string, mixed> $overrides */
    private function order(array $overrides = []): TestResponse
    {
        return $this->post(route('checkout.store'), $this->guestForm(['shipping_method' => 'store', 'pickup_store' => self::SHOP, ...$overrides]));
    }

    private function shopOrder(): Order
    {
        $order = Order::factory()->for(User::factory())->create([
            'status' => OrderStatus::Processing,
            'payment_status' => PaymentStatus::Paid,
            'locale' => 'tr',
            'tracking_number' => null,
        ]);
        $order->forceFill(['shipping_method' => 'store', 'carrier' => 'store', 'pickup_point' => self::SHOP])->save();

        return $order;
    }
}
