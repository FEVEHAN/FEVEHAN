<?php

namespace App\Domain\Analytics;

use App\Models\Order;
use App\Models\Product;
use App\Models\ReturnRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Google Analytics 4 shopping events (decision 0081, 0148).
 *
 * The browser sends view_item, add_to_cart, begin_checkout and the card
 * purchase itself, after analytics consent (js/enhance.js). The server
 * sends what the browser cannot see, with the Measurement Protocol: the
 * purchase of a bank transfer once it is paid, and every refund. Only for an
 * order whose customer consented: the browser gave its client id at
 * checkout (orders.ga_client_id); without it nothing is sent. Amounts are
 * TL with two decimals (kuruş / 100).
 */
class Ga4
{
    public const ENDPOINT = 'https://www.google-analytics.com/mp/collect';

    public static function enabled(): bool
    {
        return filled(config('shop.ga4')) && filled(config('shop.ga4_api_secret'));
    }

    /** A client id such as 1234567890.1700000000 (the _ga cookie's last two parts). */
    public static function validClientId(?string $value): ?string
    {
        return $value !== null && preg_match('/^\d{4,12}\.\d{4,12}$/', $value) === 1 ? $value : null;
    }

    /** @return array<string, mixed> */
    public static function purchaseEvent(Order $order): array
    {
        $order->loadMissing('items');

        return [
            'name' => 'purchase',
            'params' => [
                'transaction_id' => $order->number,
                'currency' => 'TRY',
                'value' => self::money(max(0, (int) $order->subtotal - (int) $order->discount_total)),
                'tax' => self::money($order->tax_total),
                'shipping' => self::money($order->shipping_total),
                ...(filled($order->coupon_code) ? ['coupon' => $order->coupon_code] : []),
                'items' => $order->items->map(fn ($item): array => [
                    'item_id' => $item->sku ?: (string) $item->product_variant_id,
                    'item_name' => $item->name,
                    'item_variant' => $item->variant_name,
                    'price' => self::money($item->unit_price),
                    'quantity' => $item->quantity,
                ])->all(),
            ],
        ];
    }

    public function purchase(Order $order): bool
    {
        if (! self::enabled() || $order->ga_client_id === null || $order->ga_purchase_sent_at !== null) {
            return false;
        }

        if (! $this->send($order->ga_client_id, self::purchaseEvent($order))) {
            return false;
        }

        $order->forceFill(['ga_purchase_sent_at' => now()])->saveQuietly();

        return true;
    }

    /** A refund event: the whole order's refund of the return, with the lines that came back. */
    public function refund(ReturnRequest $return): bool
    {
        $order = $return->order;

        if (! self::enabled() || $order === null || $order->ga_client_id === null || $order->ga_purchase_sent_at === null && ! $this->purchasedInBrowser($order)) {
            return false;
        }

        $return->loadMissing('items.orderItem');

        return $this->send($order->ga_client_id, [
            'name' => 'refund',
            'params' => [
                'transaction_id' => $order->number,
                'currency' => 'TRY',
                'value' => self::money((int) $return->refund_amount),
                'items' => $return->items->map(fn ($line): array => [
                    'item_id' => $line->orderItem?->sku ?: (string) $line->orderItem?->product_variant_id,
                    'item_name' => $line->orderItem?->name,
                    'quantity' => $line->quantity,
                    'price' => self::money((int) ($line->orderItem?->unit_price ?? 0)),
                ])->all(),
            ],
        ]);
    }

    /** A card or cash order's purchase went out of the browser on the confirmation page. */
    private function purchasedInBrowser(Order $order): bool
    {
        return $order->payment_method?->value !== 'bank_transfer';
    }

    /** @param array<string, mixed> $event */
    private function send(string $clientId, array $event): bool
    {
        try {
            return Http::timeout(5)
                ->withQueryParameters(['measurement_id' => config('shop.ga4'), 'api_secret' => config('shop.ga4_api_secret')])
                ->post(self::ENDPOINT, ['client_id' => $clientId, 'events' => [$event]])
                ->successful();
        } catch (Throwable) {
            return false;
        }
    }

    public static function money(int $kurus): float
    {
        return round($kurus / 100, 2);
    }

    /**
     * A product as a GA4 item (analytics.html › Ürün Parametreleri): the SKU
     * of the default size, the Turkish name, the kind, the scent family when
     * it is loaded, the size, the price with the discount applied and what
     * was taken off. Only what is already loaded is read: a card never
     * costs a query.
     *
     * @return array<string, mixed>
     */
    public static function item(Product $product, ?int $index = null): array
    {
        $variant = $product->relationLoaded('variants') ? $product->defaultVariant() : null;
        $price = (int) ($variant?->price ?? 0);
        $compare = (int) ($variant?->compare_at_price ?? 0);

        return array_filter([
            'item_id' => $variant?->sku ?: (string) $product->getKey(),
            'item_name' => $product->translate('name', 'tr') ?: $product->name,
            'item_category' => $product->kind_name ?: $product->type?->label(),
            'item_category2' => $product->relationLoaded('scentFamily') ? $product->scentFamily?->name : null,
            'item_variant' => $variant?->name,
            'price' => self::money($price),
            'discount' => $compare > $price ? self::money($compare - $price) : null,
            'index' => $index,
        ], fn ($value): bool => $value !== null && $value !== '');
    }

    /** The item as an attribute value (data-ga-item). */
    public static function itemJson(Product $product, ?int $index = null): string
    {
        return json_encode(self::item($product, $index), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * An event for the next page: sign_up, login, generate_lead and
     * stock_alert_signup happen on a POST that redirects, so the next page
     * carries the event (analytics-events component) and the script sends
     * it once, after consent.
     *
     * @param  array<string, mixed>  $params
     */
    public static function flash(string $name, array $params = []): void
    {
        if (blank(config('shop.ga4'))) {
            return;
        }

        $events = (array) session('ga_events', []);
        $events[] = ['name' => $name, 'params' => $params];
        session()->flash('ga_events', $events);
    }

    /** @return list<array<string, mixed>> */
    public static function pullFlashed(): array
    {
        return array_values((array) session('ga_events', []));
    }
}
