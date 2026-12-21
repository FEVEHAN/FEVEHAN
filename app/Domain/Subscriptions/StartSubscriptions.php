<?php

namespace App\Domain\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Events\SubscriptionStarted;
use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Subscription;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * "Abone Ol" paid: each subscription line of the order becomes a
 * subscription (ABN-…), once. The order is its first delivery (it goes
 * out now), the next one is interval_months away; the delivery address is
 * kept in the account and the card that paid is the one charged later.
 */
class StartSubscriptions
{
    /** @return Collection<int, Subscription> the subscriptions this call opened */
    public function fromOrder(Order $order, ?PaymentMethod $card = null): Collection
    {
        $started = collect();

        if ($order->user_id === null) {
            return $started;
        }

        $order->loadMissing('items');
        $address = null;

        foreach ($order->items as $item) {
            $months = (int) ($item->options['subscription'] ?? 0);

            if ($months < 1 || $item->product_variant_id === null || Subscription::query()->where('first_order_item_id', $item->getKey())->exists()) {
                continue;
            }

            $address ??= $this->address($order);
            $started->push($this->open($order, $item, $months, $address, $card));
        }

        foreach ($started as $subscription) {
            SubscriptionStarted::dispatch($subscription);
        }

        return $started;
    }

    private function open(Order $order, OrderItem $item, int $months, ?Address $address, ?PaymentMethod $card): Subscription
    {
        $today = now()->startOfDay();

        $subscription = new Subscription;
        $subscription->forceFill([
            'user_id' => $order->user_id,
            'product_variant_id' => $item->product_variant_id,
            'quantity' => max(1, (int) $item->quantity),
            'interval_months' => $months,
            'next_delivery_at' => $today->copy()->addMonthsNoOverflow($months)->toDateString(),
            'status' => SubscriptionStatus::Active,
            'discount' => (int) config('shop.subscription.discount', 10),
            'address_id' => $address?->getKey(),
            'payment_method_id' => $card?->getKey(),
            'started_at' => $today->toDateString(),
            'billed_for' => $today->toDateString(),
            'first_order_item_id' => $item->getKey(),
        ])->save();

        if ($order->subscription_id === null) {
            $order->forceFill(['subscription_id' => $subscription->getKey()])->save();
        }

        return $subscription;
    }

    /** The delivery address of the order as an address of the account: the same one when it is there, else kept now. */
    private function address(Order $order): ?Address
    {
        $snapshot = (array) $order->shipping_address;

        if (blank($snapshot['line'] ?? null) || blank($snapshot['city_id'] ?? null) || blank($snapshot['district_id'] ?? null)) {
            return null;
        }

        $found = Address::query()
            ->where('user_id', $order->user_id)
            ->where('first_name', $snapshot['first_name'] ?? '')
            ->where('last_name', $snapshot['last_name'] ?? '')
            ->where('line', $snapshot['line'])
            ->where('city_id', $snapshot['city_id'])
            ->where('district_id', $snapshot['district_id'])
            ->first();

        if ($found !== null) {
            return $found;
        }

        $first = ! Address::query()->where('user_id', $order->user_id)->exists();

        return Address::query()->create(Arr::only($snapshot, [
            'first_name', 'last_name', 'phone', 'phone_country', 'city_id', 'district_id', 'place_id', 'line', 'postal_code', 'delivery_note',
        ]) + [
            'user_id' => $order->user_id,
            'title' => filled($snapshot['title'] ?? null) ? $snapshot['title'] : __('Abonelik Adresi'),
            'is_default' => $first,
            'is_billing_default' => $first,
        ]);
    }
}
