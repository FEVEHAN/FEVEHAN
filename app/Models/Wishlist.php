<?php

namespace App\Models;

use Database\Factories\WishlistFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A member's favourites; share_token is the revocable read-only link
 * (/favoriler/paylasilan/?t=7k2m9q), share_opened how often it was opened.
 */
#[Fillable(['user_id', 'share_token', 'shared_at', 'share_opened'])]
class Wishlist extends Model
{
    /** @use HasFactory<WishlistFactory> */
    use HasFactory;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'share_opened' => 0,
    ];

    protected function casts(): array
    {
        return [
            'shared_at' => 'datetime',
            'share_opened' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<WishlistItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(WishlistItem::class)->latest();
    }

    public function contains(Product $product): bool
    {
        return $this->items->contains('product_id', $product->id);
    }
}
