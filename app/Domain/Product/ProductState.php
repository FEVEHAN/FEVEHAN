<?php

namespace App\Domain\Product;

use App\Enums\Availability;
use App\Enums\ProductType;
use App\Models\Product;

/**
 * The state a product page is drawn in (pages_shop.py › product variants):
 * what the buy box offers, which gallery layout and which sections the
 * page shows, and the offer's availability in the structured data. The
 * buy box (x-buy-box) reads the same facts; this is the page around it.
 *
 * Corporate: the price list by quantity (?view=b2b), only for a product
 * that can be bought now in one go.
 */
enum ProductState: string
{
    case Available = 'available';
    case SoldOut = 'sold_out';
    case Preorder = 'preorder';
    case Upcoming = 'upcoming';
    case Discontinued = 'discontinued';
    case Subscription = 'subscription';
    case Corporate = 'b2b';
    case Set = 'set';
    case GiftCard = 'gift_card';

    public static function of(Product $product, bool $corporate = false): self
    {
        $state = match (true) {
            $product->type === ProductType::GiftCard => self::GiftCard,
            $product->availability === Availability::Discontinued => self::Discontinued,
            $product->availability === Availability::Upcoming => self::Upcoming,
            $product->is_sold_out => self::SoldOut,
            $product->availability === Availability::Preorder => self::Preorder,
            $product->type === ProductType::GiftSet => self::Set,
            (bool) $product->is_subscribable => self::Subscription,
            default => self::Available,
        };

        return $corporate && $state->allowsCorporate() ? self::Corporate : $state;
    }

    /** Sold out, not yet on sale or no longer made: the page asks for an alert instead of an order. */
    public function isWaiting(): bool
    {
        return in_array($this, [self::SoldOut, self::Upcoming, self::Discontinued], true);
    }

    /** The corporate price list replaces the buy box of a product sold now, one size at a time. */
    public function allowsCorporate(): bool
    {
        return $this === self::Available;
    }

    /** Each state keeps one gallery layout (pages_shop.py › product). */
    public function galleryLayout(): string
    {
        return match ($this) {
            self::SoldOut => 'grid',
            self::Preorder, self::Set => 'featured',
            self::Upcoming, self::Discontinued => 'single',
            self::Subscription, self::Corporate => 'thumbs',
            default => 'strip',
        };
    }

    /** schema.org ItemAvailability of the offer. */
    public function schemaAvailability(): string
    {
        return 'https://schema.org/'.match ($this) {
            self::SoldOut, self::Upcoming => 'OutOfStock',
            self::Preorder => 'PreOrder',
            self::Discontinued => 'Discontinued',
            default => 'InStock',
        };
    }

    /** Another state of a public address: indexed once, at its plain address. */
    public function robots(): ?string
    {
        return $this === self::Corporate ? 'noindex, follow' : null;
    }
}
