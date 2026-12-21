<?php

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\Ga4;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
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
