<?php

namespace Tests\Feature\Pages\Checkout;

use App\Models\Order;
use App\Models\ReturnRequest;

/**
 * Guest order tracking (pages_account.py › order_tracking) and the
 * address picker's data (js/modules/address.js; decision 0106).
 */
class TrackingAndAddressTest extends CheckoutTestCase
{
    public function test_the_tracking_form_is_there(): void
    {
        $this->get(route('order-tracking'))
            ->assertOk()
            ->assertSee('Sipariş Takibi')
            ->assertSee('name="order_number"', false)
            ->assertSee('Siparişi Bul')
            ->assertSee('<h1', false)
            ->assertDontSee('<x-page-header', false);
    }

    public function test_the_number_and_the_email_show_the_order_without_the_address(): void
    {
        $order = Order::factory()->create(['email' => 'elif.demir@fevehan.com']);

        $this->post(route('order-tracking.lookup'), ['order_number' => strtolower($order->number), 'contact' => 'ELIF.DEMIR@fevehan.com'])
            ->assertStatus(303);

        $this->get(route('order-tracking'))
            ->assertOk()
            ->assertSee($order->number)
            ->assertSee('Gizliliğiniz için adres ve ürün bilgileri burada gösterilmez; hepsi onay e-postanızda.');
    }

    public function test_the_phone_finds_the_order_too(): void
    {
        $order = Order::factory()->create(['phone' => '+905320000000']);

        $this->post(route('order-tracking.lookup'), ['order_number' => $order->number, 'contact' => '0532 000 00 00'])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();
    }

    public function test_a_wrong_contact_finds_nothing(): void
    {
        $order = Order::factory()->create(['email' => 'elif.demir@fevehan.com']);

        $this->from(route('order-tracking'))
            ->post(route('order-tracking.lookup'), ['order_number' => $order->number, 'contact' => 'baska@fevehan.com'])
            ->assertSessionHasErrors('order_number');

        $this->get(route('order-tracking'))->assertDontSee('id="tr-result"', false);
    }

    public function test_a_return_number_finds_the_returns_order(): void
    {
        $return = ReturnRequest::factory()->create();
        $order = $return->order;
        $order->forceFill(['email' => 'elif.demir@fevehan.com'])->save();

        $this->post(route('order-tracking.lookup'), ['order_number' => strtolower($return->number), 'contact' => 'elif.demir@fevehan.com'])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $this->get(route('order-tracking'))->assertSee($order->number);
    }

    public function test_the_e_mail_link_fills_the_number(): void
    {
        $this->get(route('order-tracking', ['order_number' => 'iad-2026-000045']))
            ->assertOk()
            ->assertSee('value="IAD-2026-000045"', false);

        $this->get(route('order-tracking', ['order_number' => '<script>']))
            ->assertOk()
            ->assertDontSee('value="&lt;SCRIPT&gt;"', false);
    }

    public function test_the_provinces_come_with_their_districts(): void
    {
        $this->getJson(route('address.provinces'))
            ->assertOk()
            ->assertExactJson([[34, 'İstanbul', [[1421, 'Kadıköy']]]]);
    }

    public function test_a_district_lists_its_places_with_postal_codes(): void
    {
        $this->getJson(route('address.district', ['district' => 1421]))
            ->assertOk()
            ->assertExactJson([[40512, 'Caferağa', '34710']]);

        $this->getJson(route('address.district', ['district' => 999999]))->assertNotFound();
    }

    public function test_a_position_gives_the_nearest_province(): void
    {
        config(['services.geocoder.url' => null]);

        $this->getJson(route('address.locate', ['lat' => 40.98765, 'lng' => 29.02545]))
            ->assertOk()
            ->assertExactJson(['city' => 34, 'district' => null, 'place' => null]);
    }

    public function test_a_position_outside_turkiye_is_refused(): void
    {
        $this->getJson(route('address.locate', ['lat' => 48.85, 'lng' => 2.35]))->assertStatus(422);
        $this->getJson(route('address.locate'))->assertStatus(422);
    }
}
