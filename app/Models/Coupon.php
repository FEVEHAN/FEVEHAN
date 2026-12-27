<?php

namespace App\Models;

use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasTranslations;
use App\Support\Format;
use Database\Factories\CouponFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A discount code (decision 0102): public (KIS15) or personal (user_id:
 * DOGUMGUNU15, YORUM-8K2Q). value is a percent for "percent" and kuruş for
 * "amount"; every condition is on the coupon (min_basket, product_types:
 * null = every product). One coupon goes on an order (decision 0165);
 * points and a gift card go with it. order_id is the order that earned it
 * (a review coupon).
 */
#[Fillable([
    'code', 'type', 'value', 'min_basket', 'max_discount', 'product_types', 'starts_at', 'expires_at', 'usage_limit',
    'per_user_limit', 'used_count', 'single_use', 'user_id', 'order_id', 'source', 'source_label',
    'description', 'is_active',
])]
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use Audited, HasFactory, HasTranslations, SoftDeletes;

    /** @var array<int, string> */
    protected array $translatable = ['source_label', 'description'];

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'value' => 0,
        'min_basket' => 0,
        'used_count' => 0,
        'single_use' => false,
        'source' => 'campaign',
        'is_active' => true,
    ];

    protected static function booted(): void
    {
        static::saving(function (Coupon $coupon): void {
            $coupon->code = mb_strtoupper(trim($coupon->code));
        });
    }

    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'source' => CouponSource::class,
            'value' => 'integer',
            'min_basket' => 'integer',
            'max_discount' => 'integer',
            'product_types' => 'array',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'usage_limit' => 'integer',
            'per_user_limit' => 'integer',
            'used_count' => 'integer',
            'single_use' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<CouponRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /** The source line on the coupon: "Doğum Günü Hediyesi", "Gümüş Üyelik". */
    protected function sourceText(): Attribute
    {
        return Attribute::get(fn (): string => $this->source_label ?: $this->source->label());
    }

    /** The value on the coupon: "%15 İndirim", "300 TL İndirim", "Ücretsiz Kargo". */
    protected function valueLabel(): Attribute
    {
        return Attribute::get(fn (): string => match ($this->type) {
            CouponType::Percent => __(':percent İndirim', ['percent' => Format::percent($this->value)]),
            CouponType::Amount => __(':amount İndirim', ['amount' => Format::money($this->value, false)]),
            CouponType::FreeShipping => __('Ücretsiz Kargo'),
        });
    }

    protected function isExpired(): Attribute
    {
        return Attribute::get(fn (): bool => $this->expires_at !== null && $this->expires_at->isPast());
    }

    protected function isUsedUp(): Attribute
    {
        return Attribute::get(fn (): bool => $this->usage_limit !== null && $this->used_count >= $this->usage_limit);
    }

    /** Whole days left to its last day (0 on the last day). */
    public function daysLeft(): ?int
    {
        return $this->expires_at !== null ? max(0, (int) now()->startOfDay()->diffInDays($this->expires_at->copy()->startOfDay())) : null;
    }

    /** Can be applied now (active, started, not expired, not used up). */
    public function isUsable(): bool
    {
        return $this->is_active
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ! $this->is_expired
            && ! $this->is_used_up;
    }

    /** How many orders one member may use it on: a single-use coupon once; null = as many as they like. */
    public function usesPerMember(): ?int
    {
        return $this->single_use ? 1 : $this->per_user_limit;
    }

    /** The discount on a basket (kuruş) before shipping; free shipping gives 0 here. */
    public function discountFor(int $basket): int
    {
        if ($basket < $this->min_basket) {
            return 0;
        }

        $discount = match ($this->type) {
            CouponType::Percent => intdiv($basket * $this->value, 100),
            CouponType::Amount => min($basket, $this->value),
            CouponType::FreeShipping => 0,
        };

        return $this->max_discount !== null ? min($discount, $this->max_discount) : $discount;
    }

    /** @param  Builder<Coupon>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** @param  Builder<Coupon>  $query */
    public function scopeForCode(Builder $query, string $code): void
    {
        $query->where('code', mb_strtoupper(trim($code)));
    }
}
