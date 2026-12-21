<?php

namespace App\Domain\Product;

use App\Models\Product;
use App\Models\ProductVariant;
use Carbon\CarbonInterface;

/**
 * One product on a wishlist, the member's (wishlist_items) or the guest's
 * (the session) alike: the size it was saved in, the price it had then
 * and when it was saved, so the list can say what changed since.
 */
final readonly class WishlistEntry
{
    public function __construct(
        public Product $product,
        public ?ProductVariant $variant,
        public int $addedPrice,
        public CarbonInterface $addedAt,
    ) {}

    /** The saved size's price now (else the default size's), kuruş. */
    public function currentPrice(): ?int
    {
        return $this->variant?->price ?? $this->product->price;
    }

    /** How much cheaper it is than when it was saved, kuruş (0 when it is not). */
    public function priceDrop(): int
    {
        $now = $this->currentPrice();

        return $now === null ? 0 : max(0, $this->addedPrice - $now);
    }

    /** The size to check for stock: the saved one, else the default. */
    public function stockVariant(): ?ProductVariant
    {
        return $this->variant ?? $this->product->defaultVariant();
    }

    /** Can go in the cart now with the wishlist's “add all”. */
    public function isBuyable(): bool
    {
        $variant = $this->stockVariant();

        return $this->product->is_purchasable && ($variant === null || ! $variant->is_sold_out);
    }
}
