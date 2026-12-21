<?php

namespace App\Domain\Orders;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Returns\ReturnRequestService;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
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
use App\Events\ReturnRefunded;
use App\Events\ReturnRejected;
use App\Events\ShipmentDelayed;
use App\Models\AdminNote;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Models\User;
use App\Support\Localization\Locales;
use Carbon\CarbonInterface;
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
    ];

    public function __construct(
        private OrderReservations $reservations,
        private LoyaltyService $loyalty,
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

    public function canMarkPaid(Order $order): bool
    {
        return $order->status === OrderStatus::PendingPayment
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
     * Nothing in the order is shipped: gift cards and event tickets only. It
     * is delivered when paid and issued, so the team closes it with
     * "Teslim Edildi" without a parcel (decision 0151).
     */
    public function isDigitalOnly(Order $order): bool
    {
        $items = $order->items()->with('product')->get();

        return $items->isNotEmpty() && $items->every(fn (OrderItem $item): bool => $item->product !== null && ! $item->product->type->isPhysical());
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
        return in_array($order->payment_status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true)
            && $this->refundableAmount($order) > 0;
    }

    /** What is left to pay back (kuruş): the captured money minus earlier refunds. */
    public function refundableAmount(Order $order): int
    {
        $payments = $order->payments()->where('status', '!=', PaymentStatus::Failed->value)->get();

        $captured = (int) $payments
            ->filter(fn (Payment $payment): bool => in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded], true))
            ->sum('amount');
        $refunded = (int) $payments->sum('refunded_amount');

        if ($captured === 0 && in_array($order->payment_status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true)) {
            $captured = $order->payable_amount;
        }

        return max(0, $captured - $refunded);
    }

    /**
     * Units of each line not yet in a parcel: order_item_id => quantity.
     * A parcel without a line list (shipments.items null) carried the whole order.
     *
     * @return array<int, int>
     */
    public function unshippedQuantities(Order $order): array
    {
        $shipments = $order->shipments()->get();
        $remaining = $order->items()->get()
            ->mapWithKeys(fn (OrderItem $item): array => [$item->getKey() => $item->quantity])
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
                'status' => OrderStatus::Processing,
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
                note: $partial || ! $firstParcel ? $this->both('Kısmi gönderim: :count ürün', ['count' => array_sum($parcel)]) : null);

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
                    ? [
                        'tr' => __('Yeni tahmini teslim: :date', ['date' => date_text($details['expected_at'], 'long', 'tr')], 'tr'),
                        'en' => __('Yeni tahmini teslim: :date', ['date' => date_text($details['expected_at'], 'long', 'en')], 'en'),
                    ]
                    : null,
                default => filled($details['branch'] ?? null)
                    ? $this->both('Paket :branch şubesinde bekliyor', ['branch' => $details['branch']])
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
     * The store cancels an open order: the stock comes back, the coupon use,
     * the gift card spend and the points are given back
     * (OrderReservations::release, safe to run again from the OrderCancelled
     * listener; 50-loyalty.md § 5), the money is refunded in full.
     * E-mail: order-cancelled or transfer-cancelled.
     */
    public function cancel(Order $order, string $reasonCode, string $note, ?User $by = null, bool $restock = true): Order
    {
        $this->ensure(array_key_exists($reasonCode, self::CANCEL_REASONS), __('İptal nedeni geçersiz.'));

        $order = DB::transaction(function () use ($order, $note, $by, $restock): Order {
            $order = $this->lockOrder($order);
            $this->ensure($this->canCancel($order), __('Bu sipariş iptal edilemez.'));
            $now = now();

            if ($restock) {
                foreach ($order->items()->get() as $item) {
                    $this->restock($item->product_variant_id, $item->quantity - $item->returned_quantity);
                }
            }

            $this->reservations->release($order);
            $order->shipments()->where('carrier', StorePickup::METHOD)->update(['status' => ShipmentStatus::Returned->value]);

            $paid = in_array($order->payment_status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true);

            if ($paid) {
                $order->payments()->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::PartiallyRefunded->value])->get()
                    ->each(fn (Payment $payment) => $payment->forceFill(['status' => PaymentStatus::Refunded, 'refunded_amount' => $payment->amount])->save());
            }

            $order->forceFill([
                'status' => OrderStatus::Cancelled,
                'payment_status' => $paid ? PaymentStatus::Refunded : PaymentStatus::Cancelled,
                'cancelled_at' => $now,
                'cancel_reason' => $note,
            ])->save();

            $this->event($order, 'cancelled', $by, notify: true, note: ['tr' => $note, 'en' => $note]);

            return $order;
        });

        OrderCancelled::dispatch($order, $reasonCode);

        return $order;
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
     * Money back without a return (a goodwill refund, a missing item): the
     * last payments are reduced first. The customer gets order-updated.
     */
    public function refund(Order $order, int $amount, string $reason, ?User $by = null): Order
    {
        $order = DB::transaction(function () use ($order, $amount, $reason, $by): Order {
            $order = $this->lockOrder($order);
            $this->ensure($this->canRefund($order), __('Bu sipariş için para iadesi yapılamaz.'));
            $this->ensure($amount > 0 && $amount <= $this->refundableAmount($order), __('İade tutarı iade edilebilir tutarı aşıyor.'));

            $this->applyRefund($order, $amount);
            $this->event($order, 'refunded', $by, notify: true, note: $this->both(':amount iade edildi: :reason', [
                'amount' => money($amount), 'reason' => $reason,
            ]));

            return $order;
        });

        OrderUpdated::dispatch($order, ['refund' => ['from' => null, 'to' => $amount, 'reason' => $reason]]);

        return $order;
    }

    /* ---- Returns ---------------------------------------------------------------------------- */

    public function canApproveReturn(ReturnRequest $return): bool
    {
        return $return->status === ReturnStatus::Requested;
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

    /** What the return pays back when the lines carry no amount: their share of the lines' price. */
    public function suggestedRefund(ReturnRequest $return): int
    {
        $items = $return->items()->with('orderItem')->get();
        $stored = (int) $items->sum('refund_amount');

        if ($stored > 0) {
            return $stored;
        }

        return (int) $items->sum(fn (ReturnItem $item): int => $item->orderItem !== null
            ? intdiv($item->orderItem->line_total * $item->quantity, max(1, $item->orderItem->quantity))
            : 0);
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
     * The check passed: the money goes back to the card it came from or as
     * a gift card balance (store_credit). The order lines are marked
     * returned; the order becomes "Kısmen İade Edildi" or "İade Edildi".
     * E-mail: refund.
     */
    public function refundReturn(ReturnRequest $return, int $amount, ?User $by = null, bool $restock = false): ReturnRequest
    {
        $return = DB::transaction(function () use ($return, $amount, $by, $restock): ReturnRequest {
            $return = $this->lockReturn($return);
            $this->ensure($this->canRefundReturn($return), __('Bu iade için para iadesi yapılamaz.'));

            $order = $this->lockOrder($return->order()->firstOrFail());
            $storeCredit = $return->refund_to === 'store_credit';
            $this->ensure($amount > 0, __('İade tutarı sıfırdan büyük olmalı.'));
            $this->ensure($storeCredit || $amount <= $this->refundableAmount($order), __('İade tutarı iade edilebilir tutarı aşıyor.'));

            $this->markLinesReturned($return, $restock);

            if ($storeCredit) {
                $this->issueStoreCredit($return, $order, $amount);
            } else {
                $this->applyRefund($order, $amount);
            }

            $return->forceFill(['status' => ReturnStatus::Refunded, 'refund_amount' => $amount, 'refunded_at' => now()])->save();
            $this->settleOrderAfterReturn($order, $by);
            $this->event($order, 'refunded', $by, notify: true, note: $this->both(':amount iade edildi: :reason', [
                'amount' => money($amount), 'reason' => $return->number,
            ]));
            $this->note($return, __('Para iadesi yapıldı: :amount.', ['amount' => money($amount)]), $by);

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

    /** Spreads a refund over the captured payments, the newest first, and sets the order's payment status. */
    private function applyRefund(Order $order, int $amount): void
    {
        $left = $amount;

        $payments = $order->payments()
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::PartiallyRefunded->value])
            ->latest('id')
            ->get();

        foreach ($payments as $payment) {
            if ($left <= 0) {
                break;
            }

            $take = min($left, $payment->amount - $payment->refunded_amount);

            if ($take <= 0) {
                continue;
            }

            $refunded = $payment->refunded_amount + $take;
            $payment->forceFill([
                'refunded_amount' => $refunded,
                'status' => $refunded >= $payment->amount ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded,
            ])->save();
            $left -= $take;
        }

        $order->forceFill([
            'payment_status' => $this->refundableAmount($order) > 0 ? PaymentStatus::PartiallyRefunded : PaymentStatus::Refunded,
        ])->save();
    }

    /**
     * The returned units are marked on the order lines and their points
     * are reverted (LoyaltyService::revert, keyed by the return number so a
     * repeat writes nothing; 50-loyalty.md § 5).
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
     */
    private function event(Order $order, string $code, ?User $by, bool $notify = false, ?string $location = null, ?array $note = null, ?CarbonInterface $at = null): void
    {
        $order->events()->create([
            'status' => $code,
            'note' => $note,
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
     * A sentence in both languages for a translatable column.
     *
     * @param  array<string, mixed>  $replace
     * @return array{tr: string, en: string}
     */
    private function both(string $key, array $replace = []): array
    {
        return ['tr' => __($key, $replace, 'tr'), 'en' => __($key, $replace, 'en')];
    }

    private function plain(mixed $value): mixed
    {
        return $value instanceof CarbonInterface ? $value->toDateString() : $value;
    }
}
