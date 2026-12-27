<?php

namespace App\Domain\Orders;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Returns\ReturnRequestService;
use App\Domain\Returns\ReturnWindow;
use App\Domain\Subscriptions\SubscriptionManager;
use App\Domain\Tickets\Tickets;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductType;
use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Events\DeliveryFailed;
use App\Events\ExchangeShipped;
use App\Events\InvoiceIssued;
use App\Events\OrderCancelled;
use App\Events\OrderDelivered;
use App\Events\OrderPaid;
use App\Events\OrderReadyForPickup;
use App\Events\OrderShipped;
use App\Events\OrderUpdated;
use App\Events\OutForDelivery;
use App\Events\PaymentLinkSent;
use App\Events\ReturnApproved;
use App\Events\ReturnArrived;
use App\Events\ReturnCodeRenewed;
use App\Events\ReturnRefunded;
use App\Events\ReturnRejected;
use App\Events\ShipmentDelayed;
use App\Models\AdminNote;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Models\User;
use App\Support\Localization\Locales;
use Carbon\CarbonInterface;
use Closure;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Every status change of an order and of its returns, in one place
 * (docs/40-blueprints/orders.md › Durum geçişleri). The panel's actions,
 * the checkout and the account pages call these methods; none of them
 * writes a status directly.
 *
 * Each method checks that the move is allowed (DomainException with a
 * translated message when not), writes the change, the stock, the money
 * and the history (order_events for the customer's timeline, admin_notes
 * for what only the team sees) in one transaction, and dispatches the
 * event that sends the e-mail after the transaction commits.
 *
 * Order life cycle:
 *
 *     pending_payment ─(markPaid | process)→ processing ─(ship)→ shipped ─(deliver)→ delivered
 *            └────────────── cancel ─────────────┘                    returns → partially_returned → returned
 *
 * Return life cycle:
 *
 *     requested ─(approveReturn)→ in_transit ─(markReturnArrived)→ inspecting ─(refundReturn)→ refunded
 *         └──────────── rejectReturn ───────────────┘          └─(shipExchange)→ exchanged
 */
final class OrderStatusTransitions
{
    /** Where an order may go from each status. */
    public const ORDER_FLOW = [
        'pending_payment' => ['processing', 'cancelled'],
        'processing' => ['shipped', 'cancelled'],
        'shipped' => ['delivered'],
        'delivered' => ['partially_returned', 'returned'],
        'partially_returned' => ['partially_returned', 'returned'],
        'cancelled' => [],
        'returned' => [],
    ];

    /** Where a return may go from each status. */
    public const RETURN_FLOW = [
        'requested' => ['in_transit', 'inspecting', 'rejected', 'cancelled'],
        'in_transit' => ['inspecting', 'rejected', 'cancelled'],
        'inspecting' => ['refunded', 'exchanged', 'rejected'],
        'refunded' => [],
        'exchanged' => [],
        'rejected' => [],
        'cancelled' => [],
    ];

    /** Why the store cancels an order (OrderCancelled::$reason). */
    public const CANCEL_REASONS = [
        'store' => 'Mağaza İptali',
        'customer' => 'Müşteri İsteği',
        'transfer_expired' => 'Havale Süresi Doldu',
        'payment' => 'Ödeme Alınamadı',
        'pickup_expired' => 'Mağazadan Teslim Süresi Doldu',
    ];

    public function __construct(
        private OrderReservations $reservations,
        private OrderRefunds $refunds,
        private LoyaltyService $loyalty,
        private Tickets $tickets,
        private JarRefills $jarRefills,
        private SubscriptionManager $subscriptions,
        private GiftReceipts $giftReceipts,
    ) {}

    public static function allows(OrderStatus $from, OrderStatus $to): bool
    {
        return in_array($to->value, self::ORDER_FLOW[$from->value] ?? [], true);
    }

    public static function allowsReturn(ReturnStatus $from, ReturnStatus $to): bool
    {
        return in_array($to->value, self::RETURN_FLOW[$from->value] ?? [], true);
    }

    /* ---- What is possible now (the panel shows an action only then) ----------------------- */

    /** Its money has not come yet, also when the workshop started before it (process). */
    public function canMarkPaid(Order $order): bool
    {
        return in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Delivered], true)
            && in_array($order->payment_status, [PaymentStatus::Pending, PaymentStatus::Failed], true)
            && $order->payment_method !== PaymentMethod::CashOnDelivery;
    }

    public function canProcess(Order $order): bool
    {
        return $order->status === OrderStatus::PendingPayment;
    }

    public function canShip(Order $order): bool
    {
        if ($order->isStorePickup() || $this->isDigitalOnly($order)) {
            return false;
        }

        return $order->status === OrderStatus::Processing
            || ($order->status === OrderStatus::Shipped && $this->unshippedQuantities($order) !== []);
    }

    /** A Mağazadan Teslim order is prepared; the shop can be told to hand it over. */
    public function canMarkReadyForPickup(Order $order): bool
    {
        return $order->isStorePickup() && $order->status === OrderStatus::Processing;
    }

    /** Shipped, and a parcel is still on its way (the carrier can report on it). */
    public function canReportCarrier(Order $order): bool
    {
        return $order->status === OrderStatus::Shipped && ! $order->isStorePickup() && $this->openShipments($order)->isNotEmpty();
    }

    /** Shipped, and no line waits for a later parcel. */
    public function canDeliver(Order $order): bool
    {
        return ($order->status === OrderStatus::Shipped && $this->unshippedQuantities($order) === [])
            || ($order->status === OrderStatus::Processing && $this->isDigitalOnly($order));
    }

    /**
     * Nothing in the order is shipped: gift cards and event tickets only
     * (read again from the table: a step may have just changed its lines).
     * It is delivered by e-mail and closes by itself once paid
     * (closeDigital, decision 0169).
     */
    public function isDigitalOnly(Order $order): bool
    {
        return Order::shipsNothing($order->items()->with('product')->get());
    }

    /** Until the parcel leaves; a shop order also while it waits there uncollected. */
    public function canCancel(Order $order): bool
    {
        return self::allows($order->status, OrderStatus::Cancelled)
            || ($order->isStorePickup() && $order->status === OrderStatus::Shipped);
    }

    public function canSendPaymentLink(Order $order): bool
    {
        return $order->status === OrderStatus::PendingPayment
            && in_array($order->payment_status, [PaymentStatus::Pending, PaymentStatus::Failed], true)
            && $order->payable_amount > 0;
    }

    public function canIssueInvoice(Order $order): bool
    {
        return $order->getAttribute('invoice_number') === null
            && in_array($order->status, [OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Delivered], true);
    }

    public function canUpdate(Order $order): bool
    {
        return in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::Processing, OrderStatus::Shipped], true);
    }

    public function canRefund(Order $order): bool
    {
        return $order->isPaid() && $this->returnableAmount($order) > 0;
    }

    /**
     * Something of the order can still be taken out of it: while it is open
     * a unit that is not in a parcel, the rest of the order staying; once it
     * is delivered a gift card or a ticket. Not while a card attempt is
     * open for the amount as it is.
     */
    public function canCancelLines(Order $order): bool
    {
        if (! $order->isPaid() && $order->payments()->where('status', PaymentStatus::Pending->value)->exists()) {
            return false;
        }

        return match (true) {
            in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::Processing, OrderStatus::Shipped], true) => $this->unitsLeft($order) > 1 && $this->cancellableQuantities($order) !== [],
            in_array($order->status, [OrderStatus::Delivered, OrderStatus::PartiallyReturned], true) => $order->isPaid() && $this->cancellableQuantities($order) !== [],
            default => false,
        };
    }

    /**
     * Units that can still be taken out of the order, order_item_id =>
     * quantity: those not in a parcel, the gift cards nobody spent from,
     * the tickets nobody came in with. A delivered product comes back with
     * a return instead.
     *
     * @return array<int, int>
     */
    public function cancellableQuantities(Order $order): array
    {
        $open = $order->status->wasDelivered() ? [] : $this->unshippedQuantities($order);

        foreach ($order->items()->with('product')->get() as $item) {
            $units = match ($item->product?->type) {
                ProductType::GiftCard => $this->unspentCards($item)->count(),
                ProductType::EventTicket => $this->tickets->openSeats($item),
                default => 0,
            };

            if ($units > 0) {
                $open[(int) $item->getKey()] = min($units, $item->quantity - $item->returned_quantity);
            }
        }

        return array_filter($open, fn (int $quantity): bool => $quantity > 0);
    }

    /** The price of a gift card the order bought can go back: paid, and nobody has spent from it (gift card terms § 8). */
    public function canRefundGiftCard(GiftCard $card): bool
    {
        $order = $card->orderItem?->order;

        return $order !== null && $order->isPaid() && $card->closed_at === null && ! $card->isSpentFrom();
    }

    /** What the payments can still give back (kuruş), less what a return gave as a gift card balance. */
    public function refundableAmount(Order $order): int
    {
        return min($this->refunds->moneyLeft($order), $this->refunds->returnable($order));
    }

    /**
     * What the order can still give back the way it was paid (kuruş): the
     * money left on the payments and what was paid with a gift card, which
     * goes back to that card (gift card terms § 6).
     */
    public function returnableAmount(Order $order): int
    {
        return $this->refunds->returnable($order);
    }

    /**
     * Units of each line not yet in a parcel: order_item_id => quantity.
     * What is sent by e-mail (a gift card, a ticket) never waits for one. A
     * parcel without a line list (shipments.items null) carried the whole order.
     *
     * @return array<int, int>
     */
    public function unshippedQuantities(Order $order): array
    {
        $shipments = $order->shipments()->get();
        $remaining = $order->items()->with('product')->get()
            ->filter(fn (OrderItem $item): bool => $item->product === null || $item->product->type->isPhysical())
            ->mapWithKeys(fn (OrderItem $item): array => [$item->getKey() => $item->quantity - $item->returned_quantity])
            ->all();

        foreach ($shipments as $shipment) {
            if ($shipment->parcel_items === []) {
                return [];
            }

            foreach ($shipment->parcel_items as $line) {
                $id = (int) $line['order_item_id'];

                if (isset($remaining[$id])) {
                    $remaining[$id] -= (int) $line['quantity'];
                }
            }
        }

        return array_filter($remaining, fn (int $quantity): bool => $quantity > 0);
    }

    /* ---- Order ------------------------------------------------------------------------------ */

    /**
     * A bank transfer (or a payment taken outside the site) arrived: the
     * money is recorded, the order goes to the workshop. E-mail: payment-received.
     */
    public function markPaid(Order $order, ?User $by = null, ?string $reference = null, ?CarbonInterface $paidAt = null): Order
    {
        $order = DB::transaction(function () use ($order, $by, $reference, $paidAt): Order {
            $order = $this->lockOrder($order);
            $this->ensure($this->canMarkPaid($order), __('Bu sipariş ödendi olarak işaretlenemez.'));
            $paidAt ??= now();

            $order->payments()->create([
                'provider' => $order->payment_method === PaymentMethod::BankTransfer ? 'transfer' : 'manual',
                'method' => $order->payment_method,
                'status' => PaymentStatus::Paid,
                'amount' => $order->payable_amount,
                'refunded_amount' => 0,
                'reference' => $reference,
                'paid_at' => $paidAt,
            ]);

            $order->forceFill([
                'payment_status' => PaymentStatus::Paid,
                'paid_at' => $paidAt,
                'status' => $order->status === OrderStatus::PendingPayment ? OrderStatus::Processing : $order->status,
            ])->save();

            $this->event($order, 'payment_received', $by, notify: true);

            return $order;
        });

        OrderPaid::dispatch($order);

        return $order;
    }

    /** The workshop starts on an order before its payment (the payment stays pending). */
    public function process(Order $order, ?User $by = null): Order
    {
        return DB::transaction(function () use ($order, $by): Order {
            $order = $this->lockOrder($order);
            $this->ensure($this->canProcess($order), __('Bu sipariş hazırlığa alınamaz.'));

            $order->forceFill(['status' => OrderStatus::Processing])->save();
            $this->note($order, __('Sipariş, ödeme beklenmeden hazırlığa alındı.'), $by);

            return $order;
        });
    }

    /**
     * A parcel leaves: the whole order, or the given lines (order_item_id =>
     * quantity) for a partial shipment. The order is "Kargoda" from the first
     * parcel; the last parcel completes it. E-mail: shipped or partial-shipment.
     *
     * @param  array<int, int>|null  $lines
     */
    public function ship(
        Order $order,
        string $carrier,
        string $trackingNumber,
        ?array $lines = null,
        ?CarbonInterface $estimatedFrom = null,
        ?CarbonInterface $estimatedTo = null,
        ?User $by = null,
    ): Shipment {
        [$order, $shipment, $partial] = DB::transaction(function () use ($order, $carrier, $trackingNumber, $lines, $estimatedFrom, $estimatedTo, $by): array {
            $order = $this->lockOrder($order);
            $this->ensure($this->canShip($order), __('Bu sipariş kargoya verilemez.'));
            $this->ensure(array_key_exists($carrier, (array) config('shop.carriers')), __('Kargo firması geçersiz.'));

            $remaining = $this->unshippedQuantities($order);
            $this->ensure($remaining !== [], __('Gönderilecek ürün kalmadı.'));

            $parcel = $this->parcelLines($remaining, $lines);
            $left = array_sum($remaining) - array_sum($parcel);
            $partial = $left > 0;
            $firstParcel = ! $order->shipments()->exists();
            $now = now();

            $shipment = $order->shipments()->create([
                'carrier' => $carrier,
                'tracking_number' => $trackingNumber,
                'status' => ShipmentStatus::Shipped,
                'events' => [['status' => 'shipped', 'at' => $now->toIso8601String(), 'location' => config('shop.carriers.'.$carrier)]],
                'shipped_at' => $now,
            ]);

            if ($partial || ! $firstParcel) {
                $shipment->forceFill([
                    'items' => json_encode(collect($parcel)->map(fn (int $quantity, int $id): array => ['order_item_id' => $id, 'quantity' => $quantity])->values()->all()),
                ])->save();
            }

            $order->forceFill([
                'status' => OrderStatus::Shipped,
                'carrier' => $carrier,
                'tracking_number' => $trackingNumber,
                'shipped_at' => $order->shipped_at ?? $now,
                'estimated_delivery_from' => $estimatedFrom ?? $order->estimated_delivery_from,
                'estimated_delivery_to' => $estimatedTo ?? $estimatedFrom ?? $order->estimated_delivery_to,
            ])->save();

            $this->event($order, 'shipped', $by, notify: true, location: (string) config('shop.carriers.'.$carrier),
                note: $partial || ! $firstParcel ? $this->bothChoice('{1} Kısmi gönderim: :count ürün|[2,*] Kısmi gönderim: :count ürün', array_sum($parcel)) : null);

            return [$order, $shipment, $partial || ! $firstParcel];
        });

        OrderShipped::dispatch($order, $shipment, $partial);

        return $shipment;
    }

    /**
     * A Mağazadan Teslim order waits at its shop: the whole order is one
     * "parcel" of the shop, its tracking number the code the customer shows.
     * deliver() closes it when it is handed over. E-mail: store-pickup-ready.
     */
    public function readyForPickup(Order $order, ?User $by = null): Shipment
    {
        [$order, $shipment] = DB::transaction(function () use ($order, $by): array {
            $order = $this->lockOrder($order);
            $this->ensure($this->canMarkReadyForPickup($order), __('Bu sipariş mağazada hazır olarak işaretlenemez.'));

            $shop = StorePickup::find($order->getAttribute('pickup_point'));
            $this->ensure($shop !== null, __('Siparişin mağazası Satış Noktaları’nda bulunamadı.'));

            $code = StorePickup::code();
            $now = now();

            $shipment = $order->shipments()->create([
                'carrier' => StorePickup::METHOD,
                'tracking_number' => $code,
                'status' => ShipmentStatus::Shipped,
                'events' => [['status' => 'shipped', 'at' => $now->toIso8601String(), 'location' => $shop['name']]],
                'shipped_at' => $now,
            ]);

            $order->forceFill([
                'status' => OrderStatus::Shipped,
                'carrier' => StorePickup::METHOD,
                'tracking_number' => $code,
                'shipped_at' => $now,
            ])->save();

            $this->event($order, 'ready_for_pickup', $by, notify: true, location: $shop['name']);

            return [$order, $shipment];
        });

        OrderReadyForPickup::dispatch($order, $shipment);

        return $shipment;
    }

    /** The parcel reached the customer; a cash-on-delivery order is paid now. E-mail: none (automations start). */
    public function deliver(Order $order, ?CarbonInterface $deliveredAt = null, ?User $by = null): Order
    {
        $order = DB::transaction(function () use ($order, $deliveredAt, $by): Order {
            $order = $this->lockOrder($order);
            $this->ensure($this->canDeliver($order), __('Bu sipariş teslim edildi olarak işaretlenemez.'));
            $this->ensure($this->isDigitalOnly($order) || $this->unshippedQuantities($order) === [], __('Önce kalan ürünleri kargoya verin.'));
            $deliveredAt ??= now();

            $order->shipments()->where('status', '!=', ShipmentStatus::Delivered->value)->get()
                ->each(fn (Shipment $shipment) => $shipment->forceFill(['status' => ShipmentStatus::Delivered, 'delivered_at' => $deliveredAt])->save());

            if ($order->payment_method === PaymentMethod::CashOnDelivery && $order->payment_status === PaymentStatus::Pending) {
                $order->payments()->create([
                    'provider' => 'cash_on_delivery',
                    'method' => PaymentMethod::CashOnDelivery,
                    'status' => PaymentStatus::Paid,
                    'amount' => $order->payable_amount,
                    'refunded_amount' => 0,
                    'paid_at' => $deliveredAt,
                ]);

                $order->forceFill(['payment_status' => PaymentStatus::Paid, 'paid_at' => $deliveredAt]);
            }

            $order->forceFill(['status' => OrderStatus::Delivered, 'delivered_at' => $deliveredAt])->save();
            $this->event($order, 'delivered', $by, notify: true, at: $deliveredAt);

            return $order;
        });

        OrderDelivered::dispatch($order);

        return $order;
    }

    /**
     * A paid order without a parcel has nothing left to wait for: what it
     * bought opened with the payment and goes out by e-mail, so it closes
     * here by itself instead of waiting for the team (decision 0169). Called
     * wherever such an order may have become paid, or may have lost its last
     * product to ship; true when it closed. E-mail: none (the gift card's
     * and the tickets' own).
     */
    public function closeDigital(Order $order): bool
    {
        $order = $order->fresh() ?? $order;

        if ($order->status !== OrderStatus::Processing || ! $order->isPaid() || ! $this->isDigitalOnly($order)) {
            return false;
        }

        $this->deliver($order);

        return true;
    }

    /** What the carrier can report on a parcel on its way. */
    public const CARRIER_REPORTS = ['out_for_delivery', 'delayed', 'failed'];

    /**
     * The carrier's word on a parcel (the panel types it, or a carrier
     * connection reports it; the order timeline and the parcel's own
     * movements keep it):
     *
     * - out_for_delivery: the parcel is out today (window_from, window_to).
     *   E-mail: out-for-delivery.
     * - delayed: the carrier gave a later date (expected_at, expected_until;
     *   the order's estimate moves with it). E-mail: shipping-delayed.
     * - failed: it could not be handed over; it waits at a branch (branch,
     *   branch_address, pickup_by). E-mail: delivery-failed.
     *
     * With no parcel named, the oldest parcel still on its way is the one.
     *
     * @param  array{window_from?: ?CarbonInterface, window_to?: ?CarbonInterface, expected_at?: ?CarbonInterface, expected_until?: ?CarbonInterface, branch?: ?string, branch_address?: ?string, pickup_by?: ?CarbonInterface}  $details
     */
    public function reportCarrier(Order $order, string $kind, array $details = [], ?User $by = null, ?Shipment $shipment = null): Shipment
    {
        $this->ensure(in_array($kind, self::CARRIER_REPORTS, true), __('Kargo bildirimi geçersiz.'));

        [$order, $shipment] = DB::transaction(function () use ($order, $kind, $details, $by, $shipment): array {
            $order = $this->lockOrder($order);
            $this->ensure($this->canReportCarrier($order), __('Bu sipariş için kargo bildirimi girilemez.'));

            $open = $this->openShipments($order);
            $shipment = $shipment !== null ? $open->firstWhere('id', $shipment->getKey()) : $open->first();
            $this->ensure($shipment !== null, __('Yoldaki paket bulunamadı.'));

            $note = match ($kind) {
                'out_for_delivery' => isset($details['window_from'], $details['window_to'])
                    ? $this->both('Bugün :from–:to arasında', ['from' => $details['window_from']->format('H:i'), 'to' => $details['window_to']->format('H:i')])
                    : null,
                'delayed' => isset($details['expected_at'])
                    ? $this->both('Yeni tahmini teslim: :date', fn (string $locale): array => ['date' => date_text($details['expected_at'], 'long', $locale)])
                    : null,
                default => filled($details['branch'] ?? null)
                    ? $this->both('Paket :branch şubesinde bekliyor', ['branch' => preg_replace('/\s+[Şş]ubesi$/u', '', (string) $details['branch'])])
                    : null,
            };
            $code = ['out_for_delivery' => 'out_for_delivery', 'delayed' => 'delayed', 'failed' => 'delivery_failed'][$kind];

            $status = match ($kind) {
                'out_for_delivery' => ShipmentStatus::OutForDelivery,
                'failed' => ShipmentStatus::Failed,
                default => $shipment->status,
            };

            $shipment->forceFill([
                'status' => $status,
                'events' => array_merge($shipment->events ?? [], [array_filter([
                    'status' => $status->value,
                    'code' => $code,
                    'at' => now()->toIso8601String(),
                    'location' => $details['branch'] ?? null,
                    'note' => $note['tr'] ?? null,
                ])]),
            ])->save();

            if ($kind === 'delayed' && isset($details['expected_at'])) {
                $order->forceFill([
                    'estimated_delivery_from' => $details['expected_at'],
                    'estimated_delivery_to' => $details['expected_until'] ?? $details['expected_at'],
                ])->save();
            }

            $this->event($order, $code, $by, notify: true, location: $details['branch'] ?? null, note: $note);

            return [$order, $shipment];
        });

        match ($kind) {
            'out_for_delivery' => OutForDelivery::dispatch($order, $details['window_from'] ?? null, $details['window_to'] ?? null),
            'delayed' => ShipmentDelayed::dispatch($order, $details['expected_at'] ?? null, $details['expected_until'] ?? null),
            default => DeliveryFailed::dispatch($order, $details['branch'] ?? null, $details['branch_address'] ?? null, $details['pickup_by'] ?? null),
        };

        return $shipment;
    }

    /** @return Collection<int, Shipment> the parcels not delivered or returned yet, oldest first */
    private function openShipments(Order $order): Collection
    {
        return $order->shipments()
            ->whereNotIn('status', [ShipmentStatus::Delivered->value, ShipmentStatus::Returned->value])
            ->orderBy('id')
            ->get();
    }

    /**
     * An open order is cancelled: the stock comes back, the coupon use, the
     * gift card spend and the points are given back
     * (OrderReservations::release, safe to run again from the OrderCancelled
     * listener; 50-loyalty.md § 5), the payments are refunded and what the
     * order opened is closed (its unused gift cards, a jar refill request,
     * the subscription it started). A bought gift card somebody already
     * spent from keeps its price and stays open (gift card terms § 8).
     * E-mail: order-cancelled or transfer-cancelled.
     */
    public function cancel(Order $order, string $reasonCode, string $note, ?User $by = null, bool $restock = true): Order
    {
        $this->ensure(array_key_exists($reasonCode, self::CANCEL_REASONS), __('İptal nedeni geçersiz.'));

        [$order, $refund] = DB::transaction(function () use ($order, $note, $by, $restock): array {
            $order = $this->lockOrder($order);
            $this->ensure($this->canCancel($order), __('Bu sipariş iptal edilemez.'));
            $items = $order->items()->get();
            $paid = $order->isPaid();
            $kept = $this->refunds->spentCardsPrice($order);
            $toPayments = $paid ? max(0, $this->refunds->moneyLeft($order) - $kept) : 0;

            foreach ($items as $item) {
                if ($restock) {
                    $this->restock($item->product_variant_id, $item->quantity - $item->returned_quantity);
                }

                $this->closeOpened($item, (int) $item->quantity);
            }

            /* The gift card part first: what stays on it is counted on the payments as they are. */
            $toGiftCard = $this->reservations->release($order);
            $this->refunds->refundPayments($order, $toPayments, added: $this->refunds->addOnMoneyLeft($order));
            $this->closeBoughtGiftCards($order, $by);
            $order->payments()->where('status', PaymentStatus::Pending->value)->update(['status' => PaymentStatus::Cancelled->value]);
            $order->shipments()->where('carrier', StorePickup::METHOD)->update(['status' => ShipmentStatus::Returned->value]);
            $this->giftReceipts->close($order);

            $order->forceFill([
                'status' => OrderStatus::Cancelled,
                'payment_status' => match (true) {
                    ! $paid => PaymentStatus::Cancelled,
                    $kept > 0 => PaymentStatus::PartiallyRefunded,
                    default => PaymentStatus::Refunded,
                },
                'cancelled_at' => now(),
                'cancel_reason' => $note,
            ])->save();

            $this->event($order, 'cancelled', $by, notify: true, note: $this->both($note));
            $this->noteInvoice($order, $by);

            return [$order, ['money' => $toPayments, 'gift_card' => $toGiftCard, 'kept' => $kept]];
        });

        OrderCancelled::dispatch($order, $reasonCode, $refund);

        return $order;
    }

    /**
     * A part of the order is cancelled before it is sent (contract § 8);
     * the rest goes on. The units leave the order as if it had been placed
     * without them, at the same prices: their share of the coupon, the
     * points, the transfer discount and the instalment interest goes with
     * them, the delivery cost stays as it was (takeOut). A paid order whose
     * invoice was issued, or that is delivered, keeps its lines and the
     * units are marked as given back (giveBackUnsent): a gift card or a
     * ticket of a delivered order goes back here, a product with a return.
     * What was paid for them goes back the way it came. E-mail:
     * order-updated.
     *
     * @param  array<int, int>  $quantities  order_item_id => units
     * @param  GiftCard|null  $card  the bought gift card to close, when it has to be this one
     */
    public function cancelLines(Order $order, array $quantities, string $note, ?User $by = null, bool $restock = true, ?GiftCard $card = null): Order
    {
        [$order, $changes, $settled] = DB::transaction(function () use ($order, $quantities, $note, $by, $restock, $card): array {
            $order = $this->lockOrder($order)->load(['items.product', 'returns.items']);
            $this->ensure($this->canCancelLines($order), __('Bu siparişten ürün çıkarılamaz.'));

            $units = $this->askedUnits($order, $quantities);
            $lines = $order->items->filter(fn (OrderItem $item): bool => isset($units[(int) $item->getKey()]))->values();
            $window = new ReturnWindow($order);
            $removed = $lines->map(fn (OrderItem $item): array => [
                'name' => $item->getTranslations('name'),
                'quantity' => $units[(int) $item->getKey()],
                'order_item_id' => (int) $item->getKey(),
                'value' => $window->worthOf($item, $units[(int) $item->getKey()]),
            ])->all();
            $reference = $order->number.'-'.($order->events()->where('status', 'lines_cancelled')->count() + 1);
            $before = (int) $order->grand_total;

            foreach ($lines as $item) {
                $count = $units[(int) $item->getKey()];

                if ($restock) {
                    $this->restock($item->product_variant_id, $count);
                }

                $this->closeCards($order, $this->unspentCards($item), $count, $card);
                $this->tickets->cancelSeats($item, $count);
                $this->closeOpened($item, $count);
            }

            $linesStay = $this->linesStay($order);
            $back = $linesStay
                ? $this->giveBackUnsent($order, $units, $reference)
                : $this->takeOut($order, $units, $reference);
            $refund = $back['money'] + $back['gift_card'];
            $this->giftReceipts->refresh($order);

            $this->event(
                $order, 'lines_cancelled', $by, notify: true,
                note: $refund > 0
                    ? $this->both(':lines · İade tutarı: :amount', fn (string $locale): array => ['lines' => $this->unitsText($removed, $locale), 'amount' => money($refund, true, $locale)])
                    : Locales::each(fn (string $locale): string => $this->unitsText($removed, $locale)),
                refund: $linesStay ? $refund : null,
            );
            $this->note($order, __('Siparişten ürün çıkarıldı: :reason', ['reason' => $note]), $by);
            $this->noteInvoice($order, $by);
            $this->settleOrderAfterReturn($order, $by);

            return [$order, [
                'lines' => ['from' => null, 'to' => $removed, 'reason' => $note],
                ...($refund > 0 ? ['refund' => ['from' => null, 'to' => $refund, 'gift_card' => $back['gift_card']]] : []),
                ...($back['points'] > 0 ? ['points' => ['from' => null, 'to' => $back['points']]] : []),
                ...((int) $order->grand_total !== $before ? ['grand_total' => ['from' => $before, 'to' => (int) $order->grand_total]] : []),
            ], $this->settleCovered($order, $by)];
        });

        /* The change first: what is paid after it is the order without the units. */
        OrderUpdated::dispatch($order, $changes);

        if ($settled) {
            OrderPaid::dispatch($order);
        }

        /* The last product to ship may have just left a paid order. */
        $this->closeDigital($order);

        return $order->refresh();
    }

    /**
     * The price of a bought gift card goes back and the card closes, asked
     * for within its days and not spent from (gift card terms § 8). E-mail:
     * order-updated, or order-cancelled when an open order held nothing else.
     */
    public function refundGiftCard(GiftCard $card, string $reason, ?User $by = null): Order
    {
        $this->ensure($this->canRefundGiftCard($card), __('Bu hediye kartının bedeli iade edilemez.'));
        $order = $card->orderItem->order;

        return $this->unitsLeft($order) === 1 && $this->canCancel($order)
            ? $this->cancel($order, 'customer', $reason, $by)
            : $this->cancelLines($order, [(int) $card->order_item_id => 1], $reason, $by, true, $card);
    }

    /**
     * What cancelling these units would do (none: the whole order), before
     * cancel() or cancelLines() does it: the cancel page, its e-mail and
     * the panel read it. total: what the units cost, in its rows; from a
     * paid order it goes back, to the payments (money) and the gift card
     * (gift_card). An order not paid yet costs that much less (payable: what
     * is left to pay), and only what its gift card paid goes back. points:
     * the points that come back. kept: the price of a bought gift card that
     * was spent from.
     *
     * @param  array<int, int>  $units  order_item_id => units
     * @return array{whole: bool, goods: int, gift_wrap: int, delivery: int, total: int, money: int, gift_card: int, points: int, kept: int, payable: int}
     */
    public function cancelParts(Order $order, array $units = []): array
    {
        $order = Order::query()->with(['items.product', 'returns.items'])->findOrFail($order->getKey());
        $paid = $order->isPaid();
        $all = $order->items->mapWithKeys(fn (OrderItem $item): array => [(int) $item->getKey() => $item->quantity - $item->returned_quantity])->all();
        $whole = ! $order->status->wasDelivered() && ($units === [] || array_sum($units) >= array_sum($all));

        if ($whole) {
            $kept = $this->refunds->spentCardsPrice($order);
            $money = $paid ? max(0, $this->refunds->moneyLeft($order) - $kept) : 0;
            $giftCard = max(0, $this->refunds->giftCardSpendLeft($order) - $this->refunds->keptOnGiftCards($order));
            $cost = $paid ? $money + $giftCard : (int) $order->grand_total;
            $points = (int) $order->points_used;
            $payable = 0;
            $units = $all;
        } else {
            $kept = 0;
            $window = new ReturnWindow($order);
            $taken = TakenOutUnits::of($order, $units);
            $linesStay = $this->linesStay($order);
            $cost = match (true) {
                $linesStay => $window->refundFor($units),
                $paid => min($taken->cost(), $this->refunds->returnable($order)),
                default => $taken->cost(),
            };
            $points = $linesStay ? $window->points($units)['returned'] : $taken->points;
            ['money' => $money, 'gift_card' => $giftCard] = $paid
                ? $this->refunds->split($order, $cost, $window->addedPart($units))
                : ['money' => 0, 'gift_card' => min($this->refunds->giftCardSpendLeft($order), $cost - min($cost, $order->payable_amount))];
            $payable = $paid ? 0 : max(0, $order->payable_amount - $cost);
        }

        return [
            'whole' => $whole,
            ...(new ReturnWindow($order))->refundParts($units, limit: $cost),
            'money' => $money,
            'gift_card' => $giftCard,
            'points' => $order->user_id !== null ? $points : 0,
            'kept' => $kept,
            'payable' => $payable,
        ];
    }

    /**
     * A signed, time-limited payment link (/odeme/ord-…/) in the order's
     * language, valid to the end of the chosen day. E-mail: payment-link.
     */
    public function sendPaymentLink(Order $order, int $validDays = 1, ?User $by = null): string
    {
        $this->ensure($this->canSendPaymentLink($order), __('Bu sipariş için ödeme bağlantısı gönderilemez.'));

        $expiresAt = now()->addDays(max(1, min(7, $validDays)))->endOfDay();
        $url = Locales::in($order->locale ?: 'tr', fn (): string => URL::temporarySignedRoute('order-pay', $expiresAt, ['order' => $order]));

        $this->note($order, __('Ödeme bağlantısı gönderildi; :date tarihine kadar geçerli.', ['date' => date_text($expiresAt, 'long').', '.time_text($expiresAt)]), $by);

        PaymentLinkSent::dispatch($order, $url);

        return $url;
    }

    /** The integrator issued the e-Arşiv invoice; the order keeps its number and link. E-mail: invoice-ready. */
    public function issueInvoice(Order $order, string $invoiceNumber, ?string $invoiceUrl = null, ?CarbonInterface $issuedAt = null, ?User $by = null): Order
    {
        $order = DB::transaction(function () use ($order, $invoiceNumber, $invoiceUrl, $issuedAt, $by): Order {
            $order = $this->lockOrder($order);
            $this->ensure($this->canIssueInvoice($order), __('Bu sipariş için fatura kaydı yapılamaz.'));

            $order->forceFill([
                'invoice_number' => mb_strtoupper(trim($invoiceNumber)),
                'invoice_url' => filled($invoiceUrl) ? $invoiceUrl : null,
                'invoiced_at' => $issuedAt ?? now(),
            ])->save();

            $this->note($order, __('e-Arşiv fatura kaydedildi: :number.', ['number' => $order->getAttribute('invoice_number')]), $by);

            return $order;
        });

        $pdf = 'invoices/'.$order->number.'.pdf';

        InvoiceIssued::dispatch($order, Storage::disk('local')->exists($pdf) ? Storage::disk('local')->path($pdf) : null);

        return $order;
    }

    /**
     * The store changes an order (address, contact, carrier, tracking,
     * delivery estimate). Only what really changed is written and sent.
     * E-mail: order-updated.
     *
     * @param  array<string, mixed>  $values  order columns; shipping_address merges into the snapshot
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public function update(Order $order, array $values, ?User $by = null): array
    {
        [$order, $changes] = DB::transaction(function () use ($order, $values, $by): array {
            $order = $this->lockOrder($order);
            $this->ensure($this->canUpdate($order), __('Bu sipariş artık değiştirilemez.'));

            $changes = [];
            $editable = ['email', 'phone', 'carrier', 'tracking_number', 'estimated_delivery_from', 'estimated_delivery_to', 'delivery_note'];

            foreach ($editable as $key) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }

                $before = $order->getAttribute($key);
                $order->forceFill([$key => $values[$key]]);
                $after = $order->getAttribute($key);

                if ($this->plain($before) !== $this->plain($after)) {
                    $changes[$key] = ['from' => $this->plain($before), 'to' => $this->plain($after)];
                }
            }

            if (isset($values['shipping_address']) && is_array($values['shipping_address'])) {
                $address = $order->shipping_address ?? [];
                $next = array_merge($address, array_intersect_key($values['shipping_address'], array_flip([
                    'first_name', 'last_name', 'phone', 'line', 'postal_code', 'delivery_note',
                ])));

                // The neighbourhood, district and city stay (they carry ids); only the street line changes.
                $oldLine = (string) ($address['line'] ?? '');
                $firstLine = (string) ($address['lines'][0] ?? $oldLine);
                $prefix = $oldLine !== '' && str_ends_with($firstLine, $oldLine) ? substr($firstLine, 0, -strlen($oldLine)) : '';
                $next['lines'] = [trim($prefix.($next['line'] ?? '')), (string) ($address['lines'][1] ?? '')];

                if ($next !== $address) {
                    $changes['shipping_address'] = ['from' => $address['lines'] ?? [], 'to' => $next['lines']];
                    $order->forceFill(['shipping_address' => $next]);
                }
            }

            $this->ensure($changes !== [], __('Değişiklik yok.'));

            if (isset($changes['carrier']) && $order->carrier !== null) {
                $this->ensure(array_key_exists($order->carrier, (array) config('shop.carriers')), __('Kargo firması geçersiz.'));
            }

            /* The parcel carries the number too: the e-mails and the carrier's sync read it there. */
            if (isset($changes['carrier']) || isset($changes['tracking_number'])) {
                $order->shipments()
                    ->where('tracking_number', $changes['tracking_number']['from'] ?? $order->tracking_number)
                    ->where('carrier', '!=', StorePickup::METHOD)
                    ->update(array_filter(['carrier' => $order->carrier, 'tracking_number' => $order->tracking_number], 'filled'));
            }

            $order->save();
            $this->note($order, __('Sipariş güncellendi: :fields.', ['fields' => implode(', ', array_keys($changes))]), $by);

            return [$order, $changes];
        });

        OrderUpdated::dispatch($order, $changes);

        return $changes;
    }

    /**
     * Money back without a return (a goodwill refund, a missing item): to
     * the last payments first, what is above them to the gift card the
     * order was paid with. The customer gets order-updated.
     */
    public function refund(Order $order, int $amount, string $reason, ?User $by = null): Order
    {
        [$order, $split] = DB::transaction(function () use ($order, $amount, $reason, $by): array {
            $order = $this->lockOrder($order);
            $this->ensure($this->canRefund($order), __('Bu sipariş için para iadesi yapılamaz.'));
            $this->ensure($amount > 0 && $amount <= $this->returnableAmount($order), __('İade tutarı iade edilebilir tutarı aşıyor.'));

            $split = $this->refunds->payBack($order, $amount, $this->both(':number iadesi', ['number' => $order->number]));
            $this->event($order, 'refunded', $by, notify: true, refund: $amount, note: $this->both(':amount iade edildi: :reason', fn (string $locale): array => [
                'amount' => money($amount, true, $locale), 'reason' => $reason,
            ]));

            return [$order, $split];
        });

        OrderUpdated::dispatch($order, ['refund' => ['from' => null, 'to' => $amount, 'reason' => $reason, 'gift_card' => $split['gift_card']]]);

        return $order;
    }

    /* ---- Returns ---------------------------------------------------------------------------- */

    public function canApproveReturn(ReturnRequest $return): bool
    {
        return $return->status === ReturnStatus::Requested;
    }

    /** The parcel has not come and the days of its drop-off code are over: a new code can be given. */
    public function canRenewReturnCode(ReturnRequest $return): bool
    {
        return in_array($return->status, [ReturnStatus::Requested, ReturnStatus::InTransit], true)
            && filled($return->return_code)
            && $return->return_code_expires_at !== null
            && $return->return_code_expires_at->copy()->endOfDay()->isPast();
    }

    public function canMarkReturnArrived(ReturnRequest $return): bool
    {
        return in_array($return->status, [ReturnStatus::Requested, ReturnStatus::InTransit], true);
    }

    public function canRefundReturn(ReturnRequest $return): bool
    {
        return $return->status === ReturnStatus::Inspecting && $return->resolution === ReturnResolution::Refund;
    }

    public function canShipExchange(ReturnRequest $return): bool
    {
        return $return->status === ReturnStatus::Inspecting && $return->resolution === ReturnResolution::Exchange;
    }

    public function canRejectReturn(ReturnRequest $return): bool
    {
        return self::allowsReturn($return->status, ReturnStatus::Rejected);
    }

    public function canCancelReturn(ReturnRequest $return): bool
    {
        return in_array($return->status, [ReturnStatus::Requested, ReturnStatus::InTransit], true);
    }

    /**
     * What the return pays back, kuruş (refundParts). The panel's refund
     * form, the return's page and the return e-mails all show this figure.
     */
    public function suggestedRefund(ReturnRequest $return): int
    {
        return $this->refundParts($return)['total'];
    }

    /**
     * The rows of the return's refund: the amount paid once it is refunded;
     * until then ReturnWindow::refundParts for its lines (what was paid for
     * them, the gift box and the delivery when they come back whole, at
     * most what the order still has to give back).
     *
     * @return array{goods: int, gift_wrap: int, delivery: int, total: int}
     */
    public function refundParts(ReturnRequest $return): array
    {
        $order = $return->order()->with(['items.product', 'returns.items'])->first();

        if ($order === null) {
            $amount = $return->status === ReturnStatus::Refunded ? (int) $return->refund_amount : 0;

            return ['goods' => $amount, 'gift_wrap' => 0, 'delivery' => 0, 'total' => $amount];
        }

        $quantities = [];

        foreach ($return->items()->get() as $item) {
            $quantities[(int) $item->order_item_id] = ($quantities[(int) $item->order_item_id] ?? 0) + (int) $item->quantity;
        }

        return (new ReturnWindow($order))->refundParts(
            $quantities,
            $return,
            ! $return->isFromGiftReceipt(),
            $return->status === ReturnStatus::Refunded ? (int) $return->refund_amount : null,
        );
    }

    /**
     * The return is accepted and the parcel is expected: the drop-off code
     * the return got when it was opened stays (a new one only when the team
     * types one or the return has none), valid again for
     * shop.return_code_days. E-mail: return-label.
     */
    public function approveReturn(ReturnRequest $return, string $carrier, ?string $code = null, ?User $by = null): ReturnRequest
    {
        $return = DB::transaction(function () use ($return, $carrier, $code, $by): ReturnRequest {
            $return = $this->lockReturn($return);
            $this->ensure($this->canApproveReturn($return), __('Bu iade onaylanamaz.'));
            $this->ensure(array_key_exists($carrier, (array) config('shop.carriers')), __('Kargo firması geçersiz.'));

            $return->forceFill([
                'status' => ReturnStatus::InTransit,
                'carrier' => $carrier,
                'return_code' => match (true) {
                    filled($code) => mb_strtoupper(trim((string) $code)),
                    filled($return->return_code) => $return->return_code,
                    default => app(ReturnRequestService::class)->newCode(),
                },
                'return_code_expires_at' => now()->addDays((int) config('shop.return_code_days'))->toDateString(),
            ])->save();

            $this->note($return, __('İade onaylandı; iade kodu :code.', ['code' => $return->return_code]), $by);

            return $return;
        });

        ReturnApproved::dispatch($return);

        return $return;
    }

    /**
     * A new drop-off code in place of the one whose days are over, valid for
     * shop.return_code_days: the customer takes it on the return's page, the
     * team gives it to a gift's recipient. E-mail: return-label.
     */
    public function renewReturnCode(ReturnRequest $return, ?User $by = null): ReturnRequest
    {
        $return = DB::transaction(function () use ($return, $by): ReturnRequest {
            $return = $this->lockReturn($return);
            $this->ensure($this->canRenewReturnCode($return), __('Bu iade için yeni kod verilemez.'));

            $return->forceFill([
                'return_code' => app(ReturnRequestService::class)->newCode(),
                'return_code_expires_at' => now()->addDays((int) config('shop.return_code_days'))->toDateString(),
            ])->save();

            $this->note($return, __('Yeni iade kodu verildi: :code.', ['code' => $return->return_code]), $by);

            return $return;
        });

        ReturnCodeRenewed::dispatch($return);

        return $return;
    }

    /** The parcel is back at the workshop; the check takes up to two working days. E-mail: return-arrived. */
    public function markReturnArrived(ReturnRequest $return, ?User $by = null): ReturnRequest
    {
        $return = DB::transaction(function () use ($return, $by): ReturnRequest {
            $return = $this->lockReturn($return);
            $this->ensure($this->canMarkReturnArrived($return), __('Bu iade için ulaştı kaydı yapılamaz.'));

            $return->forceFill([
                'status' => ReturnStatus::Inspecting,
                'received_at' => now(),
                'inspect_by' => now()->addWeekdays(2)->endOfDay(),
            ])->save();

            $this->note($return, __('İade paketi ulaştı; kontrol ediliyor.'), $by);

            return $return;
        });

        ReturnArrived::dispatch($return);

        return $return;
    }

    /**
     * The check passed: the money goes back the way it came (the payments,
     * then the gift card) or as a gift card balance (store_credit), never
     * more than the order still has to give back; nothing when it was all
     * given back before. The order lines are marked returned; the order
     * becomes "Kısmen İade Edildi" or "İade Edildi". E-mail: refund.
     */
    public function refundReturn(ReturnRequest $return, int $amount, ?User $by = null, bool $restock = false): ReturnRequest
    {
        $return = DB::transaction(function () use ($return, $amount, $by, $restock): ReturnRequest {
            $return = $this->lockReturn($return);
            $this->ensure($this->canRefundReturn($return), __('Bu iade için para iadesi yapılamaz.'));

            $order = $this->lockOrder($return->order()->firstOrFail());
            $storeCredit = $return->refund_to === 'store_credit';
            $left = $this->returnableAmount($order);
            $this->ensure($amount > 0 || ($amount === 0 && $left === 0), __('İade tutarı sıfırdan büyük olmalı.'));
            $this->ensure($amount <= $left, __('İade tutarı iade edilebilir tutarı aşıyor.'));

            $this->markLinesReturned($return, $restock);
            $split = ['money' => 0, 'gift_card' => 0];

            if ($amount > 0 && $storeCredit) {
                $this->issueStoreCredit($return, $order, $amount);
            } elseif ($amount > 0) {
                $split = $this->refunds->payBack($order, $amount, $this->both(':number iadesi', ['number' => $return->number]), $return, $this->addedPart($return, $order));
            }

            $return->forceFill([
                'status' => ReturnStatus::Refunded,
                'refund_amount' => $amount,
                'gift_card_amount' => $split['gift_card'],
                'refunded_at' => now(),
            ])->save();

            $this->settleOrderAfterReturn($order, $by);

            if ($amount > 0) {
                $this->event($order, 'refunded', $by, notify: true, note: $this->both(':amount iade edildi: :reason', fn (string $locale): array => [
                    'amount' => money($amount, true, $locale), 'reason' => $return->number,
                ]));
            }

            $this->note($return, $amount > 0
                ? __('Para iadesi yapıldı: :amount.', ['amount' => money($amount)])
                : __('İade tamamlandı; siparişin tutarı daha önce iade edilmişti.'), $by);

            return $return;
        });

        ReturnRefunded::dispatch($return);

        return $return;
    }

    /**
     * The exchange size left with the carrier as a parcel of the order; the
     * exchanged lines stay sold (no money, no points move). E-mail: exchange-shipped.
     */
    public function shipExchange(ReturnRequest $return, string $carrier, string $trackingNumber, ?User $by = null, bool $restock = false): ReturnRequest
    {
        $return = DB::transaction(function () use ($return, $carrier, $trackingNumber, $by, $restock): ReturnRequest {
            $return = $this->lockReturn($return);
            $this->ensure($this->canShipExchange($return), __('Bu iade için değişim gönderilemez.'));
            $this->ensure(array_key_exists($carrier, (array) config('shop.carriers')), __('Kargo firması geçersiz.'));

            $order = $return->order()->firstOrFail();
            $items = $return->items()->get();

            foreach ($items as $item) {
                if ($restock) {
                    $this->restock($item->orderItem()->value('product_variant_id'), $item->quantity);
                }

                if ($item->exchange_variant_id !== null) {
                    ProductVariant::query()->whereKey($item->exchange_variant_id)->where('stock', '>=', $item->quantity)->decrement('stock', $item->quantity);
                }
            }

            $now = now();
            $order->shipments()->create([
                'carrier' => $carrier,
                'tracking_number' => $trackingNumber,
                'status' => ShipmentStatus::Shipped,
                'events' => [['status' => 'shipped', 'at' => $now->toIso8601String(), 'location' => config('shop.carriers.'.$carrier), 'note' => $return->number]],
                'shipped_at' => $now,
            ])->forceFill([
                'items' => json_encode($items->map(fn (ReturnItem $item): array => ['order_item_id' => $item->order_item_id, 'quantity' => $item->quantity])->values()->all()),
            ])->save();

            $return->forceFill(['status' => ReturnStatus::Exchanged, 'tracking_number' => $trackingNumber, 'refunded_at' => $now])->save();
            $this->note($return, __('Değişim ürünü kargoya verildi: :carrier :tracking.', [
                'carrier' => config('shop.carriers.'.$carrier), 'tracking' => $trackingNumber,
            ]), $by);

            return $return;
        });

        ExchangeShipped::dispatch($return);

        return $return;
    }

    /** The return is not accepted (with the reason the customer reads). E-mail: return-rejected. */
    public function rejectReturn(ReturnRequest $return, string $reason, ?User $by = null): ReturnRequest
    {
        $return = DB::transaction(function () use ($return, $reason, $by): ReturnRequest {
            $return = $this->lockReturn($return);
            $this->ensure($this->canRejectReturn($return), __('Bu iade reddedilemez.'));

            $return->forceFill(['status' => ReturnStatus::Rejected, 'reject_reason' => $reason])->save();
            $this->note($return, __('İade reddedildi: :reason', ['reason' => $reason]), $by);

            return $return;
        });

        ReturnRejected::dispatch($return, $reason);

        return $return;
    }

    /** The customer gave up the return before sending it (no e-mail). */
    public function cancelReturn(ReturnRequest $return, string $note, ?User $by = null): ReturnRequest
    {
        return DB::transaction(function () use ($return, $note, $by): ReturnRequest {
            $return = $this->lockReturn($return);
            $this->ensure($this->canCancelReturn($return), __('Bu iade iptal edilemez.'));

            $return->forceFill(['status' => ReturnStatus::Cancelled])->save();
            $this->note($return, __('İade iptal edildi: :reason', ['reason' => $note]), $by);

            return $return;
        });
    }

    /* ---- Internals -------------------------------------------------------------------------- */

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new DomainException($message);
        }
    }

    private function lockOrder(Order $order): Order
    {
        return Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
    }

    private function lockReturn(ReturnRequest $return): ReturnRequest
    {
        return ReturnRequest::query()->whereKey($return->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * The parcel's lines: the asked quantities capped by what is left; all
     * that is left when none are asked.
     *
     * @param  array<int, int>  $remaining
     * @param  array<int, int>|null  $asked
     * @return array<int, int>
     */
    private function parcelLines(array $remaining, ?array $asked): array
    {
        if ($asked === null) {
            return $remaining;
        }

        $parcel = [];

        foreach ($asked as $id => $quantity) {
            $quantity = min((int) $quantity, $remaining[(int) $id] ?? 0);

            if ($quantity > 0) {
                $parcel[(int) $id] = $quantity;
            }
        }

        $this->ensure($parcel !== [], __('Pakete en az bir ürün ekleyin.'));

        return $parcel;
    }

    private function restock(?int $variantId, int $quantity): void
    {
        if ($variantId !== null && $quantity > 0) {
            ProductVariant::query()->whereKey($variantId)->increment('stock', $quantity);
        }
    }

    /** Units of the order not given back. */
    private function unitsLeft(Order $order): int
    {
        return (int) $order->items()->get()->sum(fn (OrderItem $item): int => $item->quantity - $item->returned_quantity);
    }

    /**
     * A part that goes back is marked on its line instead of leaving the
     * order: the invoice was issued for the order as it is, or it was
     * delivered. An order not paid yet always gets its new total, the one
     * that is still to be paid.
     */
    private function linesStay(Order $order): bool
    {
        return $order->isPaid() && ($order->getAttribute('invoice_number') !== null || $order->status->wasDelivered());
    }

    /**
     * The units asked to be taken out, checked: each still open, and not
     * the whole of an order that is still open (cancel() does that).
     *
     * @param  array<int, int>  $quantities
     * @return array<int, int>
     */
    private function askedUnits(Order $order, array $quantities): array
    {
        $open = $this->cancellableQuantities($order);
        $units = array_filter(array_map('intval', $quantities), fn (int $quantity): bool => $quantity > 0);

        $this->ensure($units !== [], __('Çıkarılacak en az bir ürün seçin.'));

        foreach ($units as $id => $quantity) {
            $this->ensure($quantity <= ($open[(int) $id] ?? 0), __('Seçilen adet, siparişten çıkarılabilecek adedi aşıyor.'));
        }

        $this->ensure($order->status->wasDelivered() || array_sum($units) < $this->unitsLeft($order), __('Siparişin tamamı için “İptal Et” eylemini kullanın.'));

        return $units;
    }

    /**
     * The units leave the order: its lines and totals become those of an
     * order placed without them at the same prices, and a paid order gives
     * back the difference. The points that paid for them come back as
     * points, in whole points.
     *
     * @param  array<int, int>  $units
     * @return array{money: int, gift_card: int, points: int} where the money of a paid order went, and the points that came back
     */
    private function takeOut(Order $order, array $units, string $reference): array
    {
        $taken = TakenOutUnits::of($order, $units);
        $cost = $taken->cost();
        $paid = $order->isPaid();
        $note = $this->both(':number iadesi', ['number' => $order->number]);

        if ($paid) {
            $back = $this->refunds->payBack($order, min($cost, $this->refunds->returnable($order)), $note, added: $taken->added);
        } else {
            /* Not paid yet: less to pay; what the gift card had covered beyond that returns to it. */
            $back = ['money' => 0, 'gift_card' => $this->refunds->restoreGiftCardSpend($order, $cost - min($cost, $order->payable_amount), $note)];
        }

        foreach ($order->items as $item) {
            $count = $units[(int) $item->getKey()] ?? 0;

            if ($count > 0) {
                $item->forceFill([
                    'quantity' => $item->quantity - $count,
                    'line_total' => $item->line_total - (int) $item->unit_price * $count,
                    'discount_total' => $item->discount_total === null ? null : $item->discount_total - $taken->coupons[(int) $item->getKey()],
                ])->save();
            }
        }

        $grand = (int) $order->grand_total - $cost;
        $order->forceFill([
            'subtotal' => (int) $order->subtotal - $taken->price,
            'discount_total' => (int) $order->discount_total - $taken->coupon(),
            'points_used' => (int) $order->points_used - $taken->points,
            'points_value' => (int) $order->points_value - $taken->pointsValue,
            'gift_wrap_total' => (int) $order->gift_wrap_total - $taken->giftWrap,
            'transfer_discount' => (int) $order->transfer_discount - $taken->transfer,
            'installment_fee' => (int) $order->getAttribute('installment_fee') - $taken->interest,
            'gift_card_total' => (int) $order->gift_card_total - $back['gift_card'],
            'grand_total' => $grand,
            'tax_total' => $grand - intdiv($grand * 100, 100 + (int) config('shop.vat_rate', 20)),
        ])->save();

        $this->loyalty->recount($order, $taken->points, $reference);

        return [...$back, 'points' => $taken->points];
    }

    /**
     * The order keeps its lines and totals (linesStay): the units are marked
     * as given back, like a return that never left.
     *
     * @param  array<int, int>  $units
     * @return array{money: int, gift_card: int, points: int}
     */
    private function giveBackUnsent(Order $order, array $units, string $reference): array
    {
        $window = new ReturnWindow($order);
        $amount = $window->refundFor($units);
        $points = $window->points($units)['returned'];

        foreach ($order->items as $item) {
            $count = $units[(int) $item->getKey()] ?? 0;

            if ($count > 0) {
                $item->forceFill(['returned_quantity' => $item->returned_quantity + $count])->save();
                $this->loyalty->revert($item, $count, $reference);
            }
        }

        $back = $amount > 0
            ? $this->refunds->payBack($order, $amount, $this->both(':number iadesi', ['number' => $order->number]), added: $window->addedPart($units))
            : ['money' => 0, 'gift_card' => 0];

        return [...$back, 'points' => $points];
    }

    /**
     * What is left of an unpaid order is covered by its gift card: nothing
     * is waited for any more, it goes on as paid. True when it does.
     */
    private function settleCovered(Order $order, ?User $by): bool
    {
        if ($order->isPaid() || $order->payable_amount > 0 || $order->payment_method === PaymentMethod::CashOnDelivery) {
            return false;
        }

        $order->payments()->create([
            'provider' => 'balance',
            'method' => $order->payment_method,
            'status' => PaymentStatus::Paid,
            'amount' => 0,
            'refunded_amount' => 0,
            'paid_at' => now(),
        ]);
        $order->forceFill([
            'payment_status' => PaymentStatus::Paid,
            'paid_at' => now(),
            'status' => $order->status === OrderStatus::PendingPayment ? OrderStatus::Processing : $order->status,
        ])->save();
        $this->event($order, 'payment_received', $by, notify: true);

        return true;
    }

    /**
     * The gift cards of a line nobody spent from.
     *
     * @return Collection<int, GiftCard>
     */
    private function unspentCards(OrderItem $item): Collection
    {
        return GiftCard::query()
            ->where('order_item_id', $item->getKey())
            ->whereNull('closed_at')
            ->whereColumn('balance', '>=', 'initial_amount')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Closes some of a line's unspent gift cards for good (first: the one
     * that has to be among them): nothing stays on a closed card. The
     * movement names the order in its text only; order_id is what the
     * order spent from a card, and that is given back with it
     * (OrderRefunds::restoreGiftCardSpend).
     *
     * @param  Collection<int, GiftCard>  $cards
     */
    private function closeCards(Order $order, Collection $cards, int $count, ?GiftCard $first = null): void
    {
        $closing = $cards->sortByDesc(fn (GiftCard $card): bool => $first !== null && $card->is($first))->take($count);

        foreach ($closing as $card) {
            $balance = (int) $card->balance;
            $card->forceFill(['balance' => 0, 'is_active' => false, 'closed_at' => now()])->save();
            $card->transactions()->create([
                'amount' => -$balance,
                'balance_after' => 0,
                'note' => $this->both('Kart kapatıldı (:number)', ['number' => $order->number]),
            ]);
        }
    }

    /**
     * The gift cards a cancelled order bought (gift card terms § 8: “Kod
     * kapatılır”): a card nobody spent from is closed with the refund, so
     * are those not opened yet. A card already spent from is not refunded
     * by the terms: it stays open with what is left on it, and the order
     * says so to the team.
     */
    private function closeBoughtGiftCards(Order $order, ?User $by): void
    {
        $cards = GiftCard::query()->whereIn('order_item_id', $order->items()->select('id'))->whereNull('closed_at')->lockForUpdate()->get();

        $this->closeCards($order, $cards->reject(fn (GiftCard $card): bool => $card->isSpentFrom()), $cards->count());

        foreach ($cards->filter(fn (GiftCard $card): bool => $card->isSpentFrom()) as $card) {
            $this->note($order, __('Bu siparişle alınan :code kodlu hediye kartından harcama yapılmış: bedeli iade edilmedi, kart açık kaldı. Kalan bakiye: :balance.', [
                'code' => $card->code, 'balance' => money((int) $card->balance),
            ]), $by);
        }
    }

    /**
     * What a line opened when it was paid ends with it: the request of a
     * jar refill, and the subscription whose first delivery it was (once
     * no unit of the line is left).
     */
    private function closeOpened(OrderItem $item, int $units): void
    {
        $this->jarRefills->cancel($item, $units);

        if ($units >= $item->quantity) {
            $this->subscriptions->cancelStartedBy($item);
        }
    }

    /** The invoice of a cancelled order, or of a part of it, has to be corrected at the integrator by hand. */
    private function noteInvoice(Order $order, ?User $by): void
    {
        if ($order->getAttribute('invoice_number') !== null) {
            $this->note($order, __(':number numaralı fatura kesilmişti; iade faturasını entegratörde düzenleyin.', ['number' => $order->getAttribute('invoice_number')]), $by);
        }
    }

    /**
     * “1 × Amber ve Sedir, 2 × Yeşil İncir”.
     *
     * @param  list<array{name: array<string, string>, quantity: int}>  $lines
     */
    private function unitsText(array $lines, string $locale): string
    {
        return implode(', ', array_map(
            fn (array $line): string => number_text($line['quantity'], locale: $locale).' × '.($line['name'][$locale] ?? $line['name'][Locales::DEFAULT] ?? (string) reset($line['name'])),
            $lines,
        ));
    }

    /**
     * The returned units are marked on the order lines and their points
     * are reverted in the same transaction (LoyaltyService::revert, keyed
     * by the return number so a repeat writes nothing; 50-loyalty.md § 5).
     * This is the only place a return moves points.
     */
    private function markLinesReturned(ReturnRequest $return, bool $restock): void
    {
        foreach ($return->items()->with('orderItem')->get() as $item) {
            $line = $item->orderItem;

            if ($line === null) {
                continue;
            }

            $quantity = min($item->quantity, $line->quantity - $line->returned_quantity);

            if ($quantity <= 0) {
                continue;
            }

            $line->forceFill(['returned_quantity' => $line->returned_quantity + $quantity])->save();
            $this->loyalty->revert($line, $quantity, $return->number);

            if ($restock) {
                $this->restock($line->product_variant_id, $quantity);
            }
        }
    }

    /** The part of a return's refund that a product added to the order later was paid with. */
    private function addedPart(ReturnRequest $return, Order $order): int
    {
        return (new ReturnWindow($order))->addedPart($return->items()->pluck('quantity', 'order_item_id')->all());
    }

    /** The refund as a gift card balance the customer can spend (refund_to = store_credit). */
    private function issueStoreCredit(ReturnRequest $return, Order $order, int $amount): void
    {
        $user = $return->user_id !== null ? User::query()->find($return->user_id) : null;
        $fromGiftReceipt = $return->isFromGiftReceipt();

        $card = GiftCard::query()->create([
            'initial_amount' => $amount,
            'balance' => $amount,
            'expires_at' => now()->addYears((int) config('shop.gift_card.years'))->toDateString(),
            'user_id' => $fromGiftReceipt ? null : $user?->getKey(),
            'recipient_name' => $fromGiftReceipt ? $return->contact_name : ($user?->full_name ?? $order->customer_name),
            'recipient_email' => $fromGiftReceipt ? $return->contact_email : ($user?->email ?? $order->email),
            'sender_name' => (string) config('shop.brand'),
            'deliver_at' => now(),
            /*
             * A member's balance is in the account at once. The gift's
             * recipient has no account: the card goes to them by e-mail
             * with its code (automations:gift-cards, within minutes).
             */
            'delivered_at' => $fromGiftReceipt ? null : now(),
            'is_active' => true,
        ]);

        GiftCardTransaction::query()->create([
            'gift_card_id' => $card->getKey(),
            'order_id' => $order->getKey(),
            'amount' => $amount,
            'balance_after' => $amount,
            'note' => $this->both(':number iadesi', ['number' => $return->number]),
        ]);
    }

    /** After a return: every unit back → returned, some → partially returned. */
    private function settleOrderAfterReturn(Order $order, ?User $by): void
    {
        $items = $order->items()->get();
        $all = $items->every(fn (OrderItem $item): bool => $item->returned_quantity >= $item->quantity);
        $some = $items->contains(fn (OrderItem $item): bool => $item->returned_quantity > 0);

        $target = $all ? OrderStatus::Returned : ($some ? OrderStatus::PartiallyReturned : null);

        if ($target !== null && self::allows($order->status, $target)) {
            $order->forceFill(['status' => $target])->save();
            $this->event($order, 'returned', $by, notify: true);
        }
    }

    /**
     * A step on the customer's timeline (order_events).
     *
     * @param  array{tr: string, en: string}|null  $note
     * @param  int|null  $refund  money given back without a return that the order's totals still hold
     */
    private function event(Order $order, string $code, ?User $by, bool $notify = false, ?string $location = null, ?array $note = null, ?CarbonInterface $at = null, ?int $refund = null): void
    {
        $order->events()->create([
            'status' => $code,
            'note' => $note,
            'refund_amount' => $refund,
            'location' => $location,
            'is_estimate' => false,
            'notify_customer' => $notify,
            'user_id' => $by?->getKey(),
            'happened_at' => $at ?? now(),
        ]);
    }

    /** A line only the team sees (admin_notes): the audit of steps the timeline has no place for. */
    private function note(Order|ReturnRequest $record, string $body, ?User $by): void
    {
        AdminNote::query()->create([
            'notable_type' => $record->getMorphClass(),
            'notable_id' => $record->getKey(),
            'user_id' => $by?->getKey(),
            'body' => $body,
        ]);
    }

    /**
     * A sentence in both languages for a translatable column. What goes
     * into it may differ by language (an amount, a date): then $replace is
     * a function of the language.
     *
     * @param  array<string, mixed>|Closure(string): array<string, mixed>  $replace
     * @return array<string, string>
     */
    private function both(string $key, array|Closure $replace = []): array
    {
        return Locales::each(fn (string $locale): string => __($key, $replace instanceof Closure ? $replace($locale) : $replace, $locale));
    }

    /**
     * A counted sentence in every language (most have a plural form).
     *
     * @return array<string, string>
     */
    private function bothChoice(string $key, int $count): array
    {
        return Locales::each(fn (string $locale): string => trans_choice($key, $count, ['count' => $count], $locale));
    }

    private function plain(mixed $value): mixed
    {
        return $value instanceof CarbonInterface ? $value->toDateString() : $value;
    }
}
