<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Models\Concerns\HasRecordNumber;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A refill subscription (ABN-2026-000012): a size every interval_months
 * with discount percent off (config shop.subscription), to an address,
 * paid with a saved card. Each delivery is its own order. Bound by number.
 */
#[Fillable([
    'number', 'user_id', 'product_variant_id', 'quantity', 'interval_months', 'next_delivery_at', 'status',
    'discount', 'address_id', 'payment_method_id', 'started_at', 'paused_until', 'cancelled_at', 'cancel_reason',
    'first_order_item_id', 'billed_for', 'payment_attempts', 'payment_failed_at',
])]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory, HasRecordNumber;

    public const NUMBER_PREFIX = 'ABN';

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'quantity' => 1,
        'status' => 'active',
        'discount' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'quantity' => 'integer',
            'interval_months' => 'integer',
            'discount' => 'integer',
            'next_delivery_at' => 'date',
            'started_at' => 'date',
            'paused_until' => 'date',
            'billed_for' => 'date',
            'payment_attempts' => 'integer',
            'payment_failed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return BelongsTo<Address, $this> */
    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->orderByDesc('placed_at');
    }

    /** The panel team's internal notes (who paused, moved or cancelled it), newest first. @return MorphMany<AdminNote, $this> */
    public function adminNotes(): MorphMany
    {
        return $this->morphMany(AdminNote::class, 'notable')->latest()->latest('id');
    }

    /** "2 Ayda Bir" (data.py › SUBSCRIPTION intervals). */
    protected function intervalLabel(): Attribute
    {
        return Attribute::get(fn (): string => $this->interval_months === 1
            ? __('Her Ay')
            : __(':count Ayda Bir', ['count' => $this->interval_months]));
    }

    /** Price of one delivery after the subscription discount, kuruş. */
    protected function unitPrice(): Attribute
    {
        return Attribute::get(fn (): int => intdiv($this->variant->price * (100 - $this->discount), 100));
    }

    /** @param  Builder<Subscription>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', SubscriptionStatus::Active);
    }

    /** @param  Builder<Subscription>  $query */
    public function scopeDue(Builder $query): void
    {
        $query->where('status', SubscriptionStatus::Active)->whereDate('next_delivery_at', '<=', now());
    }
}
