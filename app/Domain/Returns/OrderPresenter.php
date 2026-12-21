<?php

namespace App\Domain\Returns;

use App\Domain\Orders\StorePickup;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod as PaymentMethodType;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * What the order pages say about one order (pages_account.order_detail,
 * order_delivered, _summary): the money rows, how it was paid, the
 * delivery address, the invoice line, the points note, the movements.
 * Eager load items.product, payments, events, returns.items.
 */
class OrderPresenter
{
    public const BRANDS = ['visa' => 'Visa', 'mastercard' => 'Mastercard', 'master' => 'Mastercard', 'troy' => 'Troy', 'amex' => 'American Express', 'american_express' => 'American Express'];

    /** The carriers' own tracking sites (the button beside the tracking number). */
    public const CARRIER_URLS = [
        'yurtici' => 'https://www.yurticikargo.com',
        'aras' => 'https://www.araskargo.com.tr',
        'mng' => 'https://www.mngkargo.com.tr',
    ];

    public function __construct(public readonly Order $order) {}

    public function carrierUrl(?string $carrier = null): ?string
    {
        $carrier ??= $this->order->carrier;

        return $carrier !== null ? config('shop.carrier_urls.'.$carrier, self::CARRIER_URLS[$carrier] ?? null) : null;
    }

    /**
     * The parcels on their way, each with its own number (an order can leave
     * in more than one); none for a Mağazadan Teslim order, whose number is
     * the code the shop asks for.
     *
     * @return list<array{carrier: string, number: string, url: string|null}>
     */
    public function parcels(): array
    {
        $order = $this->order;

        if ($order->status !== OrderStatus::Shipped || $order->isStorePickup()) {
            return [];
        }

        $parcels = $order->shipments
            ->reject(fn (Shipment $shipment): bool => blank($shipment->tracking_number) || in_array($shipment->status, [ShipmentStatus::Delivered, ShipmentStatus::Returned], true))
            ->map(fn (Shipment $shipment): array => ['carrier' => $shipment->carrier_name, 'number' => (string) $shipment->tracking_number, 'url' => $this->carrierUrl($shipment->carrier)])
            ->values()
            ->all();

        return $parcels === [] && filled($order->tracking_number)
            ? [['carrier' => $order->carrier_name ?? __('Kargo'), 'number' => (string) $order->tracking_number, 'url' => $this->carrierUrl()]]
            : $parcels;
    }

    /** Only gift cards and tickets: nothing is handed to a carrier. */
    public function isDigital(): bool
    {
        return $this->order->items->isNotEmpty()
            && $this->order->items->every(fn (OrderItem $item): bool => $item->product !== null && ! $item->product->type->isPhysical());
    }

    /**
     * What the carrier last said, in place of the usual “on its way”: the
     * courier is out, came and could not deliver, or the estimate is over;
     * an order without a parcel. Null when there is nothing special to say.
     *
     * @return array{icon: string, tone: string|null, title: string, text: HtmlString|string}|null
     */
    public function carrierPanel(): ?array
    {
        $order = $this->order;

        if ($order->isStorePickup()) {
            return null;
        }

        if ($order->status === OrderStatus::Processing) {
            return $this->isDigital()
                ? ['icon' => 'mail', 'tone' => null, 'title' => $order->status_label, 'text' => __('Bu siparişte kargo yok; hazır olunca e-postanıza gelir.')]
                : null;
        }

        if ($order->status !== OrderStatus::Shipped) {
            return null;
        }

        $shipment = $order->latestShipment;
        $last = collect((array) $shipment?->events)->last(fn (mixed $event): bool => is_array($event) && isset($event['at']));
        $today = $last !== null && Carbon::parse($last['at'])->isToday();

        return match (true) {
            $shipment?->status === ShipmentStatus::Failed => [
                'icon' => 'alert', 'tone' => 'warning', 'title' => $shipment->status->label(),
                'text' => filled($last['location'] ?? null)
                    ? tagged(__('Kurye paketi teslim edemedi. Paketinizin beklediği yer: <0>:branch</0>. Takip numaranız ve kimliğinizle alabilirsiniz.', ['branch' => $last['location']]), ['<strong>'])
                    : __('Kurye paketi teslim edemedi. Takip numaranızla kargo firmasına sorun ya da bize yazın.'),
            ],
            $shipment?->status === ShipmentStatus::OutForDelivery && $today => [
                'icon' => 'truck', 'tone' => null, 'title' => __('Bugün Kapınızda'),
                'text' => __('Paketiniz dağıtıma çıktı; kurye bugün gelecek.'),
            ],
            $order->estimatePassed() => [
                'icon' => 'clock', 'tone' => 'warning', 'title' => $order->status_label,
                'text' => __('Tahmini teslim günü geçti; paketiniz hâlâ yolda. Takip numaranızla kargo firmasına sorun ya da bize yazın.'),
            ],
            default => null,
        };
    }

    /** “Sipariş 14 Aralık 2026”, “3 ürün”, “3.015,00 TL”: the page's byline. @return list<string> */
    public function facts(): array
    {
        return [
            __('Sipariş :date', ['date' => date_text($this->order->placed_at)]),
            __(':count ürün', ['count' => (int) $this->order->items->sum('quantity')]),
            money((int) $this->order->grand_total),
        ];
    }

    /**
     * The summary rows (x-totals): subtotal, each discount, shipping,
     * wrapping, the total.
     *
     * @return list<array<string, mixed>>
     */
    public function totals(): array
    {
        $order = $this->order;
        $free = __('Ücretsiz');
        $rows = [['label' => __('Ara Toplam'), 'value' => money((int) $order->subtotal)]];

        if ((int) $order->discount_total > 0) {
            $rows[] = ['label' => __('İndirim'), 'value' => '−'.money((int) $order->discount_total), 'kind' => 'discount', 'tag' => $order->coupon_code];
        }

        if ((int) $order->points_value > 0) {
            $rows[] = ['label' => __('Puan İndirimi'), 'value' => '−'.money((int) $order->points_value), 'kind' => 'discount'];
        }

        if ((int) $order->transfer_discount > 0) {
            $rows[] = ['label' => __('Havale İndirimi'), 'value' => '−'.money((int) $order->transfer_discount), 'kind' => 'discount'];
        }

        $rows[] = ['label' => __('Kargo'), 'value' => (int) $order->shipping_total > 0 ? money((int) $order->shipping_total) : $free];

        if ((int) $order->cod_fee > 0) {
            $rows[] = ['label' => __('Kapıda Ödeme Bedeli'), 'value' => money((int) $order->cod_fee)];
        }

        if ($order->gift_wrap || (int) $order->gift_wrap_total > 0) {
            $rows[] = ['label' => __('Hediye Paketi'), 'value' => (int) $order->gift_wrap_total > 0 ? money((int) $order->gift_wrap_total) : $free];
        }

        $rows[] = ['label' => __('Toplam'), 'value' => money((int) $order->grand_total), 'kind' => 'total'];

        return $rows;
    }

    /** “Visa •••• 4242 · Tek Çekim”, “Havale/EFT”, “Kapıda Ödeme”; a gift card part after it. */
    public function paymentLine(): string
    {
        $order = $this->order;
        /** @var Payment|null $payment */
        $payment = $order->payments->first(fn (Payment $payment): bool => $payment->method === PaymentMethodType::Card) ?? $order->payments->first();
        $method = $order->payment_method;

        if ($method === PaymentMethodType::Card && $payment !== null && filled($payment->card_last4)) {
            $brand = self::BRANDS[strtolower((string) $payment->card_brand)] ?? (string) $payment->card_brand;
            $installments = (int) ($payment->installments ?? 1);
            $line = trim($brand.' •••• '.$payment->card_last4).' · '.($installments > 1 ? __(':count Taksit', ['count' => $installments]) : __('Tek Çekim'));
        } else {
            $line = $method instanceof PaymentMethodType ? $method->label() : (string) $method;
        }

        if ((int) $order->gift_card_total > 0) {
            $line .= ' · '.__('Hediye kartı :amount', ['amount' => money((int) $order->gift_card_total)]);
        }

        return $line;
    }

    /** The card the money goes back to: “Visa •••• 4242”, null when not paid by card. */
    public function cardName(): ?string
    {
        $payment = $this->order->payments->first(fn (Payment $payment): bool => $payment->method === PaymentMethodType::Card && filled($payment->card_last4));

        if ($payment === null) {
            return null;
        }

        return trim((self::BRANDS[strtolower((string) $payment->card_brand)] ?? (string) $payment->card_brand).' •••• '.$payment->card_last4);
    }

    /**
     * A Mağazadan Teslim order's state, in place of the parcel's words: where
     * it is collected, until when; null for any other order or state.
     *
     * @return array{icon: string, tone: string|null, title: string, text: HtmlString|string}|null
     */
    public function pickupPanel(): ?array
    {
        $order = $this->order;

        if (! $order->isStorePickup()) {
            return null;
        }

        $shop = $order->pickupShop()['name'] ?? __('Mağaza');

        return match (true) {
            $order->status === OrderStatus::Processing => [
                'icon' => 'box', 'tone' => null, 'title' => $order->status_label,
                'text' => __(':shop için hazırlıyoruz; hazır olunca teslim kodunuz e-postayla gelir.', ['shop' => $shop]),
            ],
            $order->status === OrderStatus::Shipped => [
                'icon' => 'bag', 'tone' => null, 'title' => $order->status_label,
                'text' => tagged(__(':shop sizi bekliyor; son gün <0>:date</0>. Kodu ve kimliğinizi gösterin.', [
                    'shop' => $shop,
                    'date' => date_text(($order->shipped_at ?? now())->copy()->addDays(StorePickup::holdDays()), 'day'),
                ]), ['<strong>']),
            ],
            in_array($order->status, [OrderStatus::Delivered, OrderStatus::PartiallyReturned], true) => [
                'icon' => 'check', 'tone' => 'success', 'title' => __('Teslim Edildi'),
                'text' => $order->delivered_at !== null
                    ? __(':date:suffix :shop size teslim etti.', ['date' => date_text($order->delivered_at), 'suffix' => tr_suffix(date_text($order->delivered_at)), 'shop' => $shop])
                    : __(':shop size teslim etti.', ['shop' => $shop]),
            ],
            default => null,
        };
    }

    /** The order's four steps (x-order-track labels); null: the parcel's own. @return list<string>|null */
    public function trackLabels(): ?array
    {
        return $this->order->isStorePickup()
            ? [__('Sipariş Alındı'), __('Hazırlanıyor'), __('Mağazada Hazır'), __('Teslim Edildi')]
            : null;
    }

    /** The heading of the address card. */
    public function addressTitle(): string
    {
        return $this->order->isStorePickup() ? __('Teslim Alacağınız Mağaza') : __('Teslimat Adresi');
    }

    /** The delivery address as the card writes it: name, two lines, phone; a Mağazadan Teslim order's shop. */
    public function addressLines(): HtmlString
    {
        if (($shop = $this->order->pickupShop()) !== null) {
            return new HtmlString(implode('<br>', array_map(e(...), array_filter([$shop['name'], $shop['address'].', '.$shop['city'], $shop['hours'], $shop['phone_text']], 'filled'))));
        }

        $address = (array) ($this->order->shipping_address ?? []);
        $lines = array_filter([
            trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? '')),
            ...array_values((array) ($address['lines'] ?? [])),
            str_replace(' ', "\u{00A0}", self::phone((string) ($address['phone'] ?? $this->order->phone ?? ''))),
        ], 'filled');

        return new HtmlString(implode('<br>', array_map(fn (string $line): string => e($line), $lines)));
    }

    /** “e-Arşiv Fatura · Bireysel · Elif Demir” or “… · Kurumsal · Firma”. */
    public function invoiceLine(): string
    {
        $billing = (array) ($this->order->billing_address ?? $this->order->shipping_address ?? []);
        $corporate = ($billing['billing_type'] ?? null) === 'corporate';
        $name = $corporate && filled($billing['company'] ?? null)
            ? (string) $billing['company']
            : trim(($billing['first_name'] ?? '').' '.($billing['last_name'] ?? ''));

        return implode(' · ', array_filter([
            ($billing['e_invoice'] ?? false) ? __('e-Fatura') : __('e-Arşiv Fatura'),
            $corporate ? __('Kurumsal') : __('Bireysel'),
            $name,
        ], 'filled'));
    }

    /** The order's returns that still count (not rejected or withdrawn). @return \Illuminate\Support\Collection<int, ReturnRequest> */
    public function activeReturns(): Collection
    {
        return $this->order->returns->reject(fn (ReturnRequest $return): bool => in_array($return->status, [ReturnStatus::Rejected, ReturnStatus::Cancelled], true))->values();
    }

    /** The points the order earns, less what its returns took back. */
    public function points(): int
    {
        $returned = (int) $this->activeReturns()->sum('refund_amount');
        $base = max(0, $this->order->pointsBase() - $returned);

        return (int) floor($base * (float) ($this->order->points_rate ?? 1.0) / 1000);
    }

    /** The line under the totals: what the order earns and when it counts. */
    public function pointsNote(): ?string
    {
        $order = $this->order;
        $points = $this->points();

        if ($points <= 0 || in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Returned], true)) {
            return null;
        }

        if (! $order->status->wasDelivered()) {
            return __('Bu siparişten :count puan kazanacaksınız; iade süresi bitince hesabınıza geçer.', ['count' => number_text($points)]);
        }

        $returnNote = $this->activeReturns()->isNotEmpty() ? ' '.__('İadedeki ürünün puanı düşüldü.') : '';
        $deadline = $order->returnDeadline();

        if ($order->finalized_at !== null || $deadline === null || $deadline->isPast()) {
            return __('Bu siparişten :count puan kazandınız.', ['count' => number_text($points)]).$returnNote;
        }

        $day = date_text($deadline, 'day');

        return __('Bu siparişten :count puan kazandınız; :date:suffix kesinleşir.', ['count' => number_text($points), 'date' => $day, 'suffix' => tr_suffix($day)]).$returnNote;
    }

    /**
     * The movements, oldest first (x-timeline): done ones with their time
     * and place, the estimated next one as the current step.
     *
     * @return list<array{title: string, meta: string, state: string}>
     */
    public function timeline(): array
    {
        $done = $this->order->events->reject(fn (OrderEvent $event): bool => $event->is_estimate)->pluck('status')->all();

        return $this->order->events
            ->filter(fn (OrderEvent $event): bool => isset(OrderEvent::TITLES[$event->status]))
            /* An estimate goes once it happened, or once its day is over. */
            ->reject(fn (OrderEvent $event): bool => $event->is_estimate
                && (in_array($event->status, $done, true) || $event->happened_at?->copy()->endOfDay()->isPast()))
            ->sortBy(fn (OrderEvent $event): int => (int) $event->happened_at?->getTimestamp())
            ->map(function (OrderEvent $event): array {
                $at = $event->happened_at;
                $when = $event->is_estimate
                    ? __('Tahmini :date', ['date' => date_text($at, 'day')])
                    : date_text($at, 'day').', '.time_text($at);

                return [
                    'title' => $event->title,
                    'meta' => implode(' · ', array_filter([$when, $event->location], 'filled')),
                    'state' => $event->is_estimate ? 'current' : 'complete',
                ];
            })
            ->values()
            ->all();
    }

    /** The day the parcel is expected, the later end of the estimate. */
    public function expectedOn(): ?CarbonInterface
    {
        return $this->order->estimated_delivery_to ?? $this->order->estimated_delivery_from;
    }

    /** “17 Aralık, Perşembe” or “17–18 Aralık”; null before it is known and once it is over. */
    public function expectedText(): ?string
    {
        $from = $this->order->estimated_delivery_from;
        $to = $this->order->estimated_delivery_to;

        if (($from === null && $to === null) || $this->order->estimatePassed()) {
            return null;
        }

        if ($from === null || $to === null || $from->isSameDay($to)) {
            $day = CarbonImmutable::parse($from ?? $to);

            return date_text($day, 'day').', '.self::weekday($day);
        }

        $eta = $this->order->eta;

        return $eta instanceof CarbonInterface ? date_text($eta, 'day') : (string) $eta;
    }

    public static function weekday(CarbonInterface $date): string
    {
        $parts = explode(' ', date_text($date, 'weekday'));

        return (string) end($parts);
    }

    /** “+90 532 000 00 00”: a Turkish number grouped, any other as stored. */
    public static function phone(string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);

        if (str_starts_with($phone, '+90') && strlen($digits) === 12) {
            return '+90 '.substr($digits, 2, 3).' '.substr($digits, 5, 3).' '.substr($digits, 8, 2).' '.substr($digits, 10, 2);
        }

        return $phone;
    }
}
