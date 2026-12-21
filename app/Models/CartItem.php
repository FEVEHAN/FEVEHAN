<?php

namespace App\Models;

use Database\Factories\CartItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A cart line: a size and how many; options holds the label text, the
 * subscription interval or the gift card's recipient and amount.
 * added_price is the price when added ("fiyatı düştü" in the cart).
 */
#[Fillable(['cart_id', 'product_variant_id', 'quantity', 'options', 'added_price'])]
class CartItem extends Model
{
    /** @use HasFactory<CartItemFactory> */
    use HasFactory;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'quantity' => 1,
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'options' => 'array',
            'added_price' => 'integer',
        ];
    }

    /** @return BelongsTo<Cart, $this> */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** A gift card line is priced by its chosen amount (options.amount, kuruş). */
    protected function unitPrice(): Attribute
    {
        return Attribute::get(fn (): int => (int) ($this->options['amount'] ?? $this->variant->price));
    }

    protected function lineTotal(): Attribute
    {
        return Attribute::get(fn (): int => $this->unit_price * $this->quantity);
    }
}
