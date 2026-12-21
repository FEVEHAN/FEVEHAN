<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Cart\CartService;
use App\Enums\SubscriptionStatus;
use App\Events\AccountCreatedFromOrder;
use App\Events\OrderPlaced;
use App\Events\SubscriptionStarted;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Subscription;
use Illuminate\Support\Facades\Event;

/**
 * "Abone Ol" at checkout (docs/30-operations/40-automations.md › Abonelik):
 * paid by card only, the card is kept, the subscription opens when the
 * bank approves, once; the first delivery is the order itself.
 */
class SubscriptionCheckoutTest extends CheckoutTestCase
{
    public function test_a_subscription_is_paid_by_card_and_opens_when_the_bank_approves(): void
    {
        Event::fake([OrderPlaced::class, AccountCreatedFromOrder::class, SubscriptionStarted::class]);
        app(CartService::class)->add($this->variant()->getKey(), 1, ['subscription' => 2]);

        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card']))->assertRedirect(route('payment-3ds'));
        $this->assertSame(0, Subscription::query()->count(), 'Nothing opens before the bank approves.');

        $fields = $this->bankFields($this->get(route('payment-3ds'))->getContent());
        $this->post(route('payment.callback', ['provider' => 'fake']), $fields)->assertStatus(303);
        $this->post(route('payment.callback', ['provider' => 'fake']), $fields);

        $order = Order::query()->firstOrFail();
        $subscription = Subscription::query()->sole();
        $card = PaymentMethod::query()->sole();

        $this->assertSame($order->user_id, $subscription->user_id);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame(2, $subscription->interval_months);
        $this->assertSame(10, $subscription->discount);
        $this->assertSame($card->getKey(), $subscription->payment_method_id, 'The card that paid is kept for the next deliveries, whatever the box said.');
        $this->assertSame('2027-02-17', $subscription->next_delivery_at->toDateString(), 'The first delivery is this order; the next is two months on.');
        $this->assertSame('2026-12-17', $subscription->billed_for->toDateString());
        $this->assertSame('Moda Cad. No.: 12 D.: 4', $subscription->address->line);
        $this->assertSame($subscription->getKey(), $order->subscription_id);
        Event::assertDispatchedTimes(SubscriptionStarted::class, 1);
    }

    public function test_a_subscription_cannot_be_paid_by_transfer(): void
    {
        app(CartService::class)->add($this->variant()->getKey(), 1, ['subscription' => 1]);

        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'bank_transfer']))
            ->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_provider_that_keeps_no_card_closes_the_subscription(): void
    {
        config(['payments.driver' => 'paytr']);
        app(CartService::class)->add($this->variant()->getKey(), 1, ['subscription' => 1]);

        $this->post(route('checkout.store'), $this->guestForm(['payment_method' => 'card']))->assertRedirect(route('cart'));

        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_checkout_page_offers_only_the_card_for_a_subscription(): void
    {
        app(CartService::class)->add($this->variant()->getKey(), 1, ['subscription' => 2]);

        $this->get(route('checkout'))
            ->assertOk()
            ->assertSee('Abonelik kartla ödenir.')
            ->assertDontSee('name="save_card"', false);
    }

    /** @return array<string, string> */
    private function bankFields(string $html): array
    {
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $html, $matches, PREG_SET_ORDER);
        $fields = [];

        foreach ($matches as [, $name, $value]) {
            $fields[$name] = html_entity_decode($value);
        }

        unset($fields['_token']);

        return $fields;
    }
}
