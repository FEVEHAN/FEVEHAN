<?php

namespace App\Models;

use App\Domain\Orders\StorePickup;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod as PaymentMethodType;
use App\Enums\PaymentStatus;
use App\Enums\ProductType;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasRecordNumber;
use Carbon\CarbonInterface;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * An order (ORD-2026-000318): totals in kuruş, the addresses and lines as
 * they were when it was placed. Bound by number in routes
 * (/hesabim/siparisler/ord-2026-000318/).
 *
 * grand_total is what the order costs; gift_card_total is the part paid
 * by gift card, so the card or transfer pays payable_amount.
 */
#[Fillable([
    'number', 'user_id', 'subscription_id', 'status', 'payment_method', 'payment_status', 'subtotal',
    'discount_total', 'shipping_total', 'cod_fee', 'gift_wrap_total', 'transfer_discount', 'points_used',
    'points_value', 'gift_card_total', 'tax_total', 'grand_total', 'email', 'phone', 'locale', 'shipping_address',
    'billing_address', 'coupon_code', 'gift_wrap', 'gift_message', 'gift_receipt', 'customer_note', 'carrier',
    'tracking_number', 'points_rate', 'placed_at', 'paid_at', 'shipped_at', 'estimated_delivery_from',
    'estimated_delivery_to', 'delivered_at', 'delivery_note', 'cancelled_at', 'cancel_reason', 'transfer_due_at',
    'finalized_at',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use Audited, HasFactory, HasRecordNumber;

    public const NUMBER_PREFIX = 'ORD';

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'status' => 'pending_payment',
        'payment_status' => 'pending',
        'subtotal' => 0,
        'discount_total' => 0,
        'shipping_total' => 0,
        'cod_fee' => 0,
        'gift_wrap_total' => 0,
        'transfer_discount' => 0,
        'points_used' => 0,
        'points_value' => 0,
        'gift_card_total' => 0,
        'tax_total' => 0,
        'grand_total' => 0,
        'locale' => 'tr',
        'gift_wrap' => false,
        'gift_receipt' => false,
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_method' => PaymentMethodType::class,
            'payment_status' => PaymentStatus::class,
            'subtotal' => 'integer',
            'discount_total' => 'integer',
            'shipping_total' => 'integer',
            'cod_fee' => 'integer',
            'gift_wrap_total' => 'integer',
            'transfer_discount' => 'integer',
            'points_used' => 'integer',
            'points_value' => 'integer',
            'gift_card_total' => 'integer',
            'tax_total' => 'integer',
            'grand_total' => 'integer',
            'shipping_address' => 'array',
            'billing_address' => 'array',
            'gift_wrap' => 'boolean',
            'gift_receipt' => 'boolean',
            'points_rate' => 'float',
            'placed_at' => 'datetime',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'estimated_delivery_from' => 'date',
            'estimated_delivery_to' => 'date',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'transfer_due_at' => 'datetime',
            'finalized_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Whether a line is a subscription ("Abone Ol"): paid by a card that is kept for the next deliveries. */
    public function hasSubscriptionItems(): bool
    {
        $this->loadMissing('items');

        return $this->items->contains(fn (OrderItem $item): bool => ! empty($item->options['subscription']));
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /** @return HasMany<OrderEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('happened_at')->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<Shipment, $this> */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    /** @return HasOne<Shipment, $this> */
    public function latestShipment(): HasOne
    {
        return $this->hasOne(Shipment::class)->latestOfMany();
    }

    /** @return HasMany<ReturnRequest, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(ReturnRequest::class);
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** @return HasMany<CouponRedemption, $this> */
    public function couponRedemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /** @return HasMany<GiftCardTransaction, $this> */
    public function giftCardTransactions(): HasMany
    {
        return $this->hasMany(GiftCardTransaction::class);
    }

    /** @return HasOne<GiftReceipt, $this> */
    public function giftReceiptRecord(): HasOne
    {
        return $this->hasOne(GiftReceipt::class);
    }

    /** @return HasMany<PointEntry, $this> */
    public function pointEntries(): HasMany
    {
        return $this->hasMany(PointEntry::class);
    }

    /** The panel team's internal notes, newest first. @return MorphMany<AdminNote, $this> */
    public function adminNotes(): MorphMany
    {
        return $this->morphMany(AdminNote::class, 'notable')->latest()->latest('id');
    }

    protected function statusLabel(): Attribute
    {
        return Attribute::get(fn (): string => $this->isStorePickup() && $this->status === OrderStatus::Shipped ? __('Mağazada Hazır') : $this->status->label());
    }

    protected function statusTone(): Attribute
    {
        return Attribute::get(fn (): string => $this->status->tone());
    }

    /** Units in the order (2 × Amber ve Sedir + 1 × Yeşil İncir = 3). */
    protected function itemsCount(): Attribute
    {
        return Attribute::get(fn (): int => (int) $this->items->sum('quantity'));
    }

    /** What the card, transfer or courier collects after the gift card. */
    protected function payableAmount(): Attribute
    {
        return Attribute::get(fn (): int => max(0, $this->grand_total - $this->gift_card_total));
    }

    /** The address in two lines for the screen. @return array<int, string> */
    protected function shippingLines(): Attribute
    {
        return Attribute::get(fn (): array => $this->shipping_address['lines'] ?? []);
    }

    protected function customerName(): Attribute
    {
        return Attribute::get(fn (): string => trim(($this->shipping_address['first_name'] ?? '').' '.($this->shipping_address['last_name'] ?? '')));
    }

    /**
     * The delivery estimate as the order card writes it after “Tahmini
     * teslim”: one day as a date, a range as “17–18 Aralık” (or “31
     * Aralık–2 Ocak”); null before it is known.
     */
    protected function eta(): Attribute
    {
        return Attribute::get(function (): CarbonInterface|string|null {
            $from = $this->estimated_delivery_from;
            $to = $this->estimated_delivery_to;

            if ($from === null || $to === null || $from->isSameDay($to)) {
                return $from ?? $to;
            }

            return $from->month === $to->month
                ? $from->day.'–'.date_text($to, 'day')
                : date_text($from, 'day').'–'.date_text($to, 'day');
        });
    }

    /** The last estimated day is over and the order has not arrived: the date is not promised any more. */
    public function estimatePassed(): bool
    {
        $last = $this->estimated_delivery_to ?? $this->estimated_delivery_from;

        return $last !== null && $this->delivered_at === null && $last->copy()->endOfDay()->isPast();
    }

    protected function carrierName(): Attribute
    {
        return Attribute::get(fn (): ?string => match ($this->carrier) {
            null => null,
            StorePickup::METHOD => __('Mağazadan Teslim'),
            default => config('shop.carriers.'.$this->carrier, $this->carrier),
        });
    }

    /** Mağazadan Teslim: the customer collects the order at a shop (pickup_point: the shop's key). */
    public function isStorePickup(): bool
    {
        return $this->getAttribute('shipping_method') === StorePickup::METHOD;
    }

    /** @return array<string, mixed>|null the shop of a Mağazadan Teslim order */
    public function pickupShop(): ?array
    {
        return $this->isStorePickup() ? StorePickup::find($this->getAttribute('pickup_point')) : null;
    }

    /**
     * The amount that earns points (50-loyalty.md § 2): product lines
     * after the coupon and the points, without shipping, wrapping or a
     * gift card bought.
     */
    public function pointsBase(): int
    {
        $giftCards = $this->items
            ->filter(fn (OrderItem $item): bool => $item->product?->type === ProductType::GiftCard)
            ->sum('line_total');

        return max(0, $this->subtotal - (int) $giftCards - $this->discount_total - $this->points_value);
    }

    /** floor(base × rate ÷ 10 TL): 3.015 TL at Gümüş (1,5) → 452 points. */
    public function pointsToEarn(): int
    {
        return (int) floor($this->pointsBase() * ($this->points_rate ?? 1.0) / 1000);
    }

    /** Last day to start a return (delivery + return days). */
    public function returnDeadline(): ?CarbonInterface
    {
        return $this->delivered_at?->copy()->addDays((int) config('shop.return_days'))->endOfDay();
    }

    public function canBeReturned(): bool
    {
        return $this->status === OrderStatus::Delivered
            && $this->returnDeadline() !== null
            && $this->returnDeadline()->isFuture();
    }

    public function canBeCancelled(): bool
    {
        return $this->status->isOpen();
    }

    /** @param  Builder<Order>  $query */
    public function scopeForUser(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id);
    }

    /** @param  Builder<Order>  $query */
    public function scopeLatestFirst(Builder $query): void
    {
        $query->orderByDesc('placed_at')->orderByDesc('id');
    }

    /** @param  Builder<Order>  $query */
    public function scopeOfStatus(Builder $query, OrderStatus ...$statuses): void
    {
        $query->whereIn('status', $statuses);
    }
}
