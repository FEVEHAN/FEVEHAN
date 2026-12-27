<?php

namespace App\Domain\Returns;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Orders\OrderRefunds;
use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Orders\OrderSummary;
use App\Domain\Orders\RefundDestination;
use App\Domain\Orders\StorePickup;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod as PaymentMethodType;
use App\Enums\PaymentStatus;
use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Support\Format;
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
    private ?GiftCard $waitingGiftCard = null;

    private bool $waitingGiftCardRead = false;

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
        return Order::shipsNothing($this->order->items);
    }

    /** The order's next gift card still to be sent; null when all have gone out. */
    public function waitingGiftCard(): ?GiftCard
    {
        if (! $this->waitingGiftCardRead) {
            $this->waitingGiftCardRead = true;
            $this->waitingGiftCard = GiftCard::query()
                ->whereIn('order_item_id', $this->order->items->modelKeys())
                ->awaitingDelivery()
                ->orderBy('deliver_at')
                ->first();
        }

        return $this->waitingGiftCard;
    }

    /**
     * A paid order without a parcel, once it needs nothing more: gone by
     * e-mail, on its way, or its gift card waiting for the chosen day. Null
     * for any other order or state.
     *
     * @return array{icon: string, tone: string|null, title: string, text: string}|null
     */
    public function digitalPanel(): ?array
    {
        if (! $this->isDigital() || ! in_array($this->order->status, [OrderStatus::Delivered, OrderStatus::PartiallyReturned], true)) {
            return null;
        }

        $waiting = $this->waitingGiftCard();

        return match (true) {
            $waiting?->deliver_at?->isFuture() === true => [
                'icon' => 'calendar', 'tone' => null, 'title' => __('Gönderim Gününü Bekliyor'),
                'text' => __('Hediye kartı :date günü e-postayla gönderilecek.', ['date' => date_text($waiting->deliver_at, 'day')]),
            ],
            $waiting !== null => [
                'icon' => 'mail', 'tone' => null, 'title' => __('E-postayla Gönderiliyor'),
                'text' => __('Hediye kartı birkaç dakika içinde e-postayla gönderilir.'),
            ],
            default => [
                'icon' => 'check', 'tone' => 'success', 'title' => __('Teslim Edildi'),
                'text' => __('Siparişiniz e-postayla teslim edildi. E-postayı bulamıyorsanız bize yazın.'),
            ],
        };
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
                    ? tagged(__('Kurye paketi teslim edemedi. Paketinizin beklediği yer: <0>:branch</0>. Takip numaranız ve kimliğinizle alabilirsiniz.', ['branch' => OrderEvent::place($last['location'])]), ['<strong>'])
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
            trans_choice('{1} :count ürün|[0,*] :count ürün', (int) $this->order->items->sum('quantity'), ['count' => (int) $this->order->items->sum('quantity')]),
            OrderSummary::total($this->order),
        ];
    }

    /**
     * The summary rows (x-totals).
     *
     * @param  bool  $invoice  the invoice's rows, with the gift card's part in the total
     * @return list<array<string, mixed>>
     */
    public function totals(bool $invoice = false): array
    {
        return OrderSummary::rows($this->order, $invoice);
    }

    /** “Visa •••• 4242 · Tek Çekim”, “Havale / EFT”, “Kapıda Ödeme”; a gift card part after it. */
    public function paymentLine(): string
    {
        $order = $this->order;
        $payment = $order->payment_method === PaymentMethodType::Card ? $order->cardPayment() : null;
        $giftCard = (int) $order->gift_card_total;

        $line = match (true) {
            $giftCard > 0 && (int) $order->payable_amount === 0 => null,
            $payment !== null => $payment->card_label.' · '.($payment->installments > 1 ? __(':count Taksit', ['count' => $payment->installments]) : __('Tek Çekim')),
            default => $order->payment_method?->label(),
        };

        return implode(' · ', array_filter([$line, $giftCard > 0 ? __('Hediye kartı :amount', ['amount' => money($giftCard)]) : null], 'filled'));
    }

    /**
     * A cancelled order in full: its day (and why, when nobody asked for
     * it), what went back and where (or is on its way), or that nothing was
     * taken.
     */
    public function cancelledText(): string
    {
        $order = $this->order;
        $day = $order->cancelled_at !== null ? date_text($order->cancelled_at) : null;
        $back = app(OrderRefunds::class)->givenBack($order, sentBack: true);

        return implode(' ', array_filter([
            $day !== null ? $this->cancelledOnText($day) : __('Sipariş iptal edildi.'),
            $order->paid_at === null && $back['money'] === 0 ? __('Sizden ödeme alınmadı.') : null,
            $back['money'] > 0 ? $this->moneyBackText($back['money']) : null,
            $back['gift_card'] > 0 ? __(':amount hediye kartınıza geri yüklendi.', ['amount' => money($back['gift_card'])]) : null,
            $order->payment_status === PaymentStatus::PartiallyRefunded ? __('Harcama yapılan hediye kartının bedeli iade edilmedi; kart kalan bakiyesiyle geçerli.') : null,
        ]));
    }

    /** “17 Aralık 2026’da iptal edildi.”; with the reason when the shop's clock closed the order. */
    private function cancelledOnText(string $day): string
    {
        $words = ['date' => $day, 'suffix' => tr_suffix($day)];

        return match (array_search($this->order->cancel_reason, OrderStatusTransitions::CANCEL_REASONS, true)) {
            'payment', 'transfer_expired' => __(':date:suffix iptal edildi; ödeme süresinde tamamlanmadı.', $words),
            'pickup_expired' => __(':date:suffix iptal edildi; mağazadan teslim süresi doldu.', $words),
            default => __(':date:suffix iptal edildi.', $words),
        };
    }

    /** What an order that goes on has given back so far, under its totals; null when nothing. */
    public function givenBackNote(): ?string
    {
        if ($this->order->status === OrderStatus::Cancelled) {
            return null;
        }

        $refunds = app(OrderRefunds::class);
        $total = array_sum($refunds->givenBack($this->order)) + $refunds->storeCreditGiven($this->order);

        return $total > 0 ? __('Bu siparişten iade edilen toplam: :amount.', ['amount' => money($total)]) : null;
    }

    private function moneyBackText(int $amount): string
    {
        $destination = new RefundDestination($this->order, $amount);
        $card = $destination->card();
        $sent = ! $this->order->paymentRefunds()->open()->exists();
        $words = ['amount' => money($amount), 'card' => $card, 'suffix' => tr_suffix((string) $card, 'dative')];

        return match (true) {
            $card !== null && $sent => __(':amount :card:suffix iade edildi.', $words),
            $card !== null => __(':amount :card:suffix iade ediliyor.', $words),
            $destination->toCard() && $sent => __(':amount kartınıza iade edildi.', $words),
            $destination->toCard() => __(':amount kartınıza iade ediliyor.', $words),
            $sent => __(':amount banka hesabınıza gönderildi.', $words),
            default => __(':amount banka hesabınıza gönderiliyor; en geç 14 gün içinde hesabınıza geçer.', $words),
        };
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
        return match (true) {
            $this->order->isStorePickup() => __('Teslim Alacağınız Mağaza'),
            $this->isDigital() => __('Fatura Adresi'),
            default => __('Teslimat Adresi'),
        };
    }

    /**
     * The delivery address as the card writes it: name, two lines, phone; a
     * Mağazadan Teslim order's shop; the invoice address of an order with
     * nothing to ship (the only one it asked for).
     */
    public function addressLines(): HtmlString
    {
        if (($shop = $this->order->pickupShop()) !== null) {
            return new HtmlString(implode('<br>', array_map(e(...), array_filter([$shop['name'], $shop['address'].', '.$shop['city'], $shop['hours'], $shop['phone_text']], 'filled'))));
        }

        $address = (array) (($this->isDigital() ? $this->order->billing_address : null) ?? $this->order->shipping_address ?? []);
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

    /** The points the order earns, less those of the units given back or on their way back. */
    public function points(): int
    {
        $returning = $this->activeReturns()
            ->filter(fn (ReturnRequest $return): bool => $return->status->isOpen() && $return->resolution !== ReturnResolution::Exchange)
            ->flatMap(fn (ReturnRequest $return): Collection => $return->items->toBase())
            ->groupBy('order_item_id')
            ->map(fn (Collection $lines): int => (int) $lines->sum(fn (ReturnItem $line): int => (int) $line->quantity))
            ->all();

        return $this->order->user_id === null ? $this->order->pointsToEarn() : app(LoyaltyService::class)->pointsKept($this->order, $returning);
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
            return trans_choice('{1} Bu siparişten :count puan kazanacaksınız; iade süresi bitince hesabınıza geçer.|[0,*] Bu siparişten :count puan kazanacaksınız; iade süresi bitince hesabınıza geçer.', $points, ['count' => number_text($points)]);
        }

        $returnNote = $this->activeReturns()->isNotEmpty() ? ' '.__('İadedeki ürünün puanı düşüldü.') : '';
        $deadline = $order->returnDeadline();

        if ($order->finalized_at !== null || $deadline === null || $deadline->isPast()) {
            return trans_choice('{1} Bu siparişten :count puan kazandınız.|[0,*] Bu siparişten :count puan kazandınız.', $points, ['count' => number_text($points)]).$returnNote;
        }

        $day = date_text($deadline, 'day');

        return trans_choice('{1} Bu siparişten :count puan kazandınız; :date:suffix kesinleşir.|[0,*] Bu siparişten :count puan kazandınız; :date:suffix kesinleşir.', $points, ['count' => number_text($points), 'date' => $day, 'suffix' => tr_suffix($day)]).$returnNote;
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
                    'meta' => implode(' · ', array_filter([$when, OrderEvent::place($event->location), in_array($event->status, OrderEvent::LINE_CHANGES, true) ? $event->note : null], 'filled')),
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
        return Format::weekday($date);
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
