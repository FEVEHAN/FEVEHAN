<?php

namespace App\Models;

use Database\Factories\WishlistItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A favourite with the price when it was saved ("Eklediğinizden beri 300 TL düştü"). */
#[Fillable(['wishlist_id', 'product_id', 'product_variant_id', 'added_price', 'created_at'])]
class WishlistItem extends Model
{
    /** @use HasFactory<WishlistItemFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'added_price' => 'integer',
        ];
    }

    /** @return BelongsTo<Wishlist, $this> */
    public function wishlist(): BelongsTo
    {
        return $this->belongsTo(Wishlist::class);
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

    /** How much the price fell since it was saved, kuruş (0 if not). */
    protected function priceDrop(): Attribute
    {
        return Attribute::get(function (): int {
            $now = $this->variant?->price ?? $this->product->price;

            return $now === null ? 0 : max(0, $this->added_price - $now);
        });
    }
}
