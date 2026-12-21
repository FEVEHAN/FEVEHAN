<?php

namespace App\Models;

use App\Enums\Availability;
use Database\Factories\StockAlertFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Notify me": a sold-out size or an upcoming product, for an e-mail
 * (guest or member). notified_at is set when the e-mail goes out;
 * alternative_product_id is the scent suggested meanwhile. awaits_launch:
 * asked before the product went on sale, so the e-mails speak of the launch,
 * not of a restock.
 */
#[Fillable(['email', 'user_id', 'product_id', 'product_variant_id', 'alternative_product_id', 'locale', 'notified_at', 'awaits_launch'])]
class StockAlert extends Model
{
    /** @use HasFactory<StockAlertFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'notified_at' => 'datetime',
            'awaits_launch' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (StockAlert $alert): void {
            $alert->awaits_launch = Product::query()->whereKey($alert->product_id)->value('availability') === Availability::Upcoming;
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function alternative(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'alternative_product_id');
    }

    /** @param  Builder<StockAlert>  $query */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNull('notified_at');
    }
}
