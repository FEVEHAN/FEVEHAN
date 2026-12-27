<?php

namespace App\Domain\Analytics;

use App\Domain\Returns\ReturnWindow;
use App\Enums\PaymentMethod;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Support\Localization\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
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
 * TL with two decimals (kuruş / 100). A product added to a paid order
 * (OrderAddOns) is a purchase of its own, so the order's first purchase
 * never changes afterwards.
 *
 * A refund event is sent for a finished return, a cancelled order, a
 * cancelled part of it and money given back by hand. Units are worth in it
 * what their purchase counted for them (price less the coupon's share), so
 * an order that is given back whole leaves nothing in the reports.
 *
 * Item names, kinds, families and sizes are sent in Turkish whatever the
 * page's or the order's language: one product is one row in the reports,
 * not one per language.
 */
class Ga4
{
    public const ENDPOINT = 'https://www.google-analytics.com/mp/collect';

    public static function enabled(): bool
    {
        return filled(config('shop.ga4')) && filled(config('shop.ga4_api_secret'));
    }

    /** Whether the server may send events of the order: its customer consented at checkout. */
    public static function follows(?Order $order): bool
    {
        return self::enabled() && $order?->ga_client_id !== null;
    }

    /** A client id such as 1234567890.1700000000 (the _ga cookie's last two parts). */
    public static function validClientId(?string $value): ?string
    {
        return $value !== null && preg_match('/^\d{4,12}\.\d{4,12}$/', $value) === 1 ? $value : null;
    }

    /**
     * The purchases the confirmation page reports: the order as it was
     * placed, and the product added to it since.
     *
     * @return list<array<string, mixed>>
     */
    public static function purchaseEvents(Order $order): array
    {
        $order->loadMissing('items');
        $added = $order->items->filter(fn (OrderItem $item): bool => $item->isAddOn());
        $value = (int) $added->sum('line_total');

        return array_values(array_filter([
            self::purchaseEvent($order),
            $value > 0 ? [
                'name' => 'purchase',
                'params' => [
                    'transaction_id' => self::addOnTransaction($order),
                    'currency' => 'TRY',
                    'value' => self::money($value),
                    'tax' => self::money(self::vat($value)),
                    'shipping' => 0.0,
                    'items' => self::orderItems($added),
                ],
            ] : null,
        ]));
    }

    /** @return array<string, mixed> */
    public static function purchaseEvent(Order $order): array
    {
        $order->loadMissing('items');
        [$added, $items] = $order->items->partition(fn (OrderItem $item): bool => $item->isAddOn());
        $later = (int) $added->sum('line_total');

        return [
            'name' => 'purchase',
            'params' => [
                'transaction_id' => $order->number,
                'currency' => 'TRY',
                'value' => self::money(max(0, (int) $order->subtotal - $later - (int) $order->discount_total)),
                'tax' => self::money($later > 0 ? self::vat((int) $order->grand_total - $later) : $order->tax_total),
                'shipping' => self::money($order->shipping_total),
                ...(filled($order->coupon_code) ? ['coupon' => $order->coupon_code] : []),
                'items' => self::orderItems($items),
            ],
        ];
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @return list<array<string, mixed>>
     */
    private static function orderItems(Collection $items): array
    {
        return $items->map(fn (OrderItem $item): array => [
            'item_id' => $item->sku ?: (string) $item->product_variant_id,
            'item_name' => self::turkish($item, 'name'),
            'item_variant' => self::turkish($item, 'variant_name'),
            'price' => self::money($item->unit_price),
            'quantity' => $item->quantity,
        ])->values()->all();
    }

    /** “ORD-2026-000318-EK”: the purchase of the product added to the order. */
    private static function addOnTransaction(Order $order): string
    {
        return $order->number.'-EK';
    }

    /** The VAT inside an amount, as the order counts it. */
    private static function vat(int $gross): int
    {
        return $gross - intdiv($gross * 100, 100 + (int) config('shop.vat_rate', 20));
    }

    public function purchase(Order $order): bool
    {
        if (! self::follows($order) || $order->ga_purchase_sent_at !== null) {
            return false;
        }

        if (! $this->send($order->ga_client_id, [self::purchaseEvent($order)])) {
            return false;
        }

        $order->forceFill(['ga_purchase_sent_at' => now()])->saveQuietly();

        return true;
    }

    /** A finished return: the units that came back. What the team gave back less than they are worth stays in the sales. */
    public function refund(ReturnRequest $return): bool
    {
        $order = $return->order;

        if ($order === null || ! $this->isReported($order)) {
            return false;
        }

        $window = new ReturnWindow($order->loadMissing(['items.product', 'returns.items']));
        $units = $return->items->groupBy('order_item_id')->map(fn (Collection $lines): int => (int) $lines->sum('quantity'))->all();
        $worth = $window->goodsRefund($units)
            + ($return->isFromGiftReceipt() ? 0 : $window->giftWrapRefund($units, $return) + $window->deliveryRefund($units, $return));

        return $this->giveBack($order, $this->valued($window, $units), max(0, $worth - (int) $return->refund_amount));
    }

    /**
     * A cancelled order: every unit it still had. A bought gift card that
     * was spent from stays sold; what the team had given back by hand was
     * reported on its day.
     */
    public function cancellation(Order $order): bool
    {
        if (! $this->isReported($order)) {
            return false;
        }

        $window = new ReturnWindow($order->loadMissing(['items.product', 'returns.items']));
        $spentCards = GiftCard::query()->whereIn('order_item_id', $order->items->modelKeys())->whereNull('closed_at')->get()->countBy('order_item_id');
        $units = $order->items
            ->mapWithKeys(fn (OrderItem $item): array => [
                (int) $item->getKey() => (int) $item->quantity - (int) $item->returned_quantity - (int) $spentCards->get($item->getKey(), 0),
            ])
            ->filter(fn (int $count): bool => $count > 0)
            ->all();

        return $this->giveBack($order, $this->valued($window, $units), (int) $order->events()->where('status', 'refunded')->sum('refund_amount'));
    }

    /**
     * What an order gave back without a return: the units cancelled before
     * they were sent (lines), or money the team gave back by hand (refund).
     *
     * @param  array<string, array<string, mixed>>  $changes  OrderUpdated's
     */
    public function change(Order $order, array $changes): bool
    {
        if (! $this->isReported($order)) {
            return false;
        }

        if (isset($changes['lines'])) {
            $lines = collect((array) $changes['lines']['to'])->keyBy('order_item_id');

            /* Not $order->items: a line that left whole is not among them any more. */
            return $this->giveBack($order, OrderItem::query()->whereKey($lines->keys())->get()->map(fn (OrderItem $item): array => [
                'item' => $item,
                'quantity' => (int) $lines[$item->getKey()]['quantity'],
                'value' => (int) $lines[$item->getKey()]['value'],
            ]));
        }

        $amount = (int) ($changes['refund']['to'] ?? 0);

        return $amount > 0 && $this->send($order->ga_client_id, [self::refundEvent($order->number, $amount, collect())]);
    }

    /** Whether the reports hold the order's purchase: the server sent it (transfer), or the confirmation page did (paid by card or in full by its gift card, cash at the door). */
    private function isReported(Order $order): bool
    {
        return self::follows($order) && match ($order->payment_method) {
            PaymentMethod::BankTransfer => $order->ga_purchase_sent_at !== null,
            PaymentMethod::CashOnDelivery => true,
            default => $order->paid_at !== null,
        };
    }

    /**
     * Units with what their purchase counted for them, kuruş.
     *
     * @param  array<int, int>  $units  order_item_id => units
     * @return Collection<int, array{item: OrderItem, quantity: int, value: int}>
     */
    private function valued(ReturnWindow $window, array $units): Collection
    {
        return $window->order->items
            ->filter(fn (OrderItem $item): bool => isset($units[(int) $item->getKey()]))
            ->map(fn (OrderItem $item): array => [
                'item' => $item,
                'quantity' => $units[(int) $item->getKey()],
                'value' => $window->worthOf($item, $units[(int) $item->getKey()]),
            ])
            ->values();
    }

    /**
     * The refund events of units that went back, on the purchase each of
     * them belongs to.
     *
     * @param  Collection<int, array{item: OrderItem, quantity: int, value: int}>  $units
     * @param  int  $kept  the part of their worth that did not go back with them, kuruş
     */
    private function giveBack(Order $order, Collection $units, int $kept = 0): bool
    {
        if ($units->isEmpty()) {
            return false;
        }

        [$added, $own] = $units->partition(fn (array $unit): bool => $unit['item']->isAddOn());
        $keptOfOwn = min($kept, (int) $own->sum('value'));

        return $this->send($order->ga_client_id, [
            ...($own->isNotEmpty() ? [self::refundEvent($order->number, (int) $own->sum('value') - $keptOfOwn, $own)] : []),
            ...($added->isNotEmpty() ? [self::refundEvent(self::addOnTransaction($order), max(0, (int) $added->sum('value') - ($kept - $keptOfOwn)), $added)] : []),
        ]);
    }

    /**
     * @param  Collection<int, array{item: OrderItem, quantity: int, value: int}>  $units  none for money given back without a product
     * @return array<string, mixed>
     */
    private static function refundEvent(string $transaction, int $amount, Collection $units): array
    {
        return [
            'name' => 'refund',
            'params' => [
                'transaction_id' => $transaction,
                'currency' => 'TRY',
                'value' => self::money($amount),
                ...($units->isNotEmpty() ? ['items' => $units->map(fn (array $unit): array => [
                    'item_id' => $unit['item']->sku ?: (string) $unit['item']->product_variant_id,
                    'item_name' => self::turkish($unit['item'], 'name'),
                    'quantity' => $unit['quantity'],
                    'price' => self::money((int) $unit['item']->unit_price),
                ])->values()->all()] : []),
            ],
        ];
    }

    /** @param  list<array<string, mixed>>  $events */
    private function send(string $clientId, array $events): bool
    {
        try {
            return Http::timeout(5)
                ->withQueryParameters(['measurement_id' => config('shop.ga4'), 'api_secret' => config('shop.ga4_api_secret')])
                ->post(self::ENDPOINT, ['client_id' => $clientId, 'events' => $events])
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
            'item_name' => self::turkish($product, 'name'),
            'item_category' => self::turkish($product, 'kind_name') ?: $product->type?->label(Locales::DEFAULT),
            'item_category2' => $product->relationLoaded('scentFamily') && $product->scentFamily !== null ? self::turkish($product->scentFamily, 'name') : null,
            'item_variant' => $variant !== null ? Locales::in(Locales::DEFAULT, fn (): string => (string) $variant->label) : null,
            'price' => self::money($price),
            'discount' => $compare > $price ? self::money($compare - $price) : null,
            'index' => $index,
        ], fn ($value): bool => $value !== null && $value !== '');
    }

    /**
     * A cart or checkout line as a GA4 item, by the convention of item() and
     * of the purchase: the SKU (the size's id when it has none), the Turkish
     * name and the Turkish size label as the order line stores it
     * (PlaceOrder), whatever language the page is in. So view_item,
     * add_to_cart, view_cart, begin_checkout and purchase name one product
     * the same way.
     *
     * @param  object  $line  App\Domain\Cart\CartLine, or a line of the same shape
     * @return array<string, mixed>
     */
    public static function line(object $line, bool $withQuantity = true): array
    {
        $variant = ($line->variant ?? null) instanceof ProductVariant ? $line->variant : null;
        $product = ($line->product ?? null) instanceof Product ? $line->product : null;

        return array_filter([
            'item_id' => $variant?->sku ?: (string) $line->variantId,
            'item_name' => ($product !== null ? self::turkish($product, 'name') : null) ?? (string) $line->name,
            'item_variant' => Locales::in(Locales::DEFAULT, fn (): string => match (true) {
                (bool) ($line->isGiftCard ?? false) => money((int) (($line->options ?? [])['gift_card']['amount'] ?? $line->unitPrice), false),
                $variant !== null => (string) $variant->label,
                default => (string) $line->variantLabel,
            }),
            'price' => self::money((int) $line->unitPrice),
            'quantity' => $withQuantity ? (int) $line->quantity : null,
        ], fn ($value): bool => $value !== null && $value !== '');
    }

    /** A record's text in Turkish (the reports' one language); what the page shows when it has none. */
    private static function turkish(Model $record, string $attribute): ?string
    {
        $value = method_exists($record, 'translate') ? $record->translate($attribute, Locales::DEFAULT) : null;
        $value = is_string($value) && $value !== '' ? $value : $record->getAttribute($attribute);

        return is_string($value) && $value !== '' ? $value : null;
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
