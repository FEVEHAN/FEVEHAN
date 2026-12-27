<?php

namespace App\Models;

use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use Database\Factories\PointEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * A line of the points ledger (docs/30-operations/50-loyalty.md § 8).
 * Append-only: after insert only status and remaining change. points is
 * signed; remaining is what is left of an earning for FIFO spending.
 * idempotency_key makes a repeated job write nothing twice: it is built
 * from (type, source, order line) unless given ("birthday:user:12:2026").
 * meta: order_number (orders before this system), friend, product, photo.
 */
#[Fillable([
    'user_id', 'type', 'status', 'points', 'remaining', 'expires_at', 'order_id', 'order_line_id', 'source_type',
    'source_id', 'idempotency_key', 'meta', 'available_at', 'created_at',
])]
class PointEntry extends Model
{
    /** @use HasFactory<PointEntryFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'remaining' => 0,
    ];

    protected static function booted(): void
    {
        static::creating(function (PointEntry $entry): void {
            if (blank($entry->idempotency_key)) {
                $entry->idempotency_key = $entry->defaultIdempotencyKey();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => PointEntryType::class,
            'status' => PointEntryStatus::class,
            'points' => 'integer',
            'remaining' => 'integer',
            'expires_at' => 'datetime',
            'available_at' => 'datetime',
            'meta' => 'array',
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

    /** @return BelongsTo<OrderItem, $this> */
    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_line_id');
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** Earnings this spending used (FIFO trail). @return HasMany<PointRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(PointRedemption::class, 'spend_entry_id');
    }

    /** The row's first words: an order's points "Bekliyor" until final, then "Kesinleşti". */
    protected function title(): Attribute
    {
        return Attribute::get(fn (): string => match (true) {
            $this->type === PointEntryType::EarnOrder && $this->status === PointEntryStatus::Pending => __('Bekliyor'),
            $this->type === PointEntryType::EarnOrder => __('Kesinleşti'),
            default => $this->type->label(),
        });
    }

    /** "Arkadaş daveti: Deniz Y.", "Siparişte kullanıldı: ORD-2026-000203", "Doğum günü hediyesi". */
    protected function description(): Attribute
    {
        return Attribute::get(function (): string {
            $detail = match ($this->type) {
                PointEntryType::Referral => $this->meta['friend'] ?? null,
                PointEntryType::Review => trim(($this->meta['product'][app()->getLocale()] ?? $this->meta['product']['tr'] ?? '')
                    .(($this->meta['photo'] ?? false) ? ', '.__('fotoğraflı') : ''), ', '),
                PointEntryType::Birthday, PointEntryType::Welcome, PointEntryType::Expire => null,
                default => $this->order?->number ?? $this->meta['order_number'] ?? null,
            };

            return $detail !== null && $detail !== '' ? labelled($this->title, $detail) : $this->title;
        });
    }

    /** @param  Builder<PointEntry>  $query */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('status', PointEntryStatus::Available)->where('remaining', '>', 0);
    }

    /** Spending order: the earliest expiry first. @param  Builder<PointEntry>  $query */
    public function scopeFifo(Builder $query): void
    {
        $query->orderByRaw('expires_at is null')->orderBy('expires_at')->orderBy('id');
    }

    /** Available earnings that lapse within a number of days. @param  Builder<PointEntry>  $query */
    public function scopeExpiringWithin(Builder $query, int $days): void
    {
        $query->available()->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays($days));
    }

    public function defaultIdempotencyKey(): string
    {
        $parts = array_filter([
            $this->source_type !== null ? class_basename($this->source_type) : null,
            $this->source_id,
            $this->order_line_id !== null ? 'line'.$this->order_line_id : ($this->order_id !== null ? 'order'.$this->order_id : null),
            $this->meta['period'] ?? null,
        ], fn ($part): bool => $part !== null && $part !== '');

        return $this->type->value.':'.($parts === [] ? Str::uuid()->toString() : implode(':', $parts));
    }
}
