<?php

namespace App\Domain\Cart;

/**
 * One cart line as the pages draw it (<x-line-item>, <livewire:cart.line-item>,
 * the drawer, the checkout summary): built by CartService from a CartItem, its
 * variant and product, so a view never queries. Amounts are kuruş.
 *
 * Options (cart_items.options, JSON) are the add-to-cart form's choices:
 * gift_wrap, personalization {text, style}, subscription (months),
 * gift_card {amount, recipient_name, …}, box {id, type}, added_price.
 */
final readonly class CartLine
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public int $id,
        public int $productId,
        public int $variantId,
        public string $name,
        public ?string $url,
        public string $variantLabel,
        public int $quantity,
        public int $unitPrice,
        public ?int $compareAtPrice,
        public ?int $stock,
        public ?int $addedPrice,
        public bool $onSale,
        public bool $giftWrap,
        public bool $isGiftCard,
        public bool $isPersonalized,
        public ?int $subscriptionInterval,
        public ?string $shape,
        public ?string $tone,
        public mixed $image,
        public array $options = [],
        public mixed $product = null,
        public mixed $variant = null,
        /** Part of a whole set (box_set): the price already carries the set discount. */
        public bool $inSet = false,
        /** An event ticket: delivered by e-mail, nothing is shipped (decision 0151). */
        public bool $isTicket = false,
    ) {}

    /** The form key of the line (items[{key}][quantity], remove={key}). */
    public function key(): string
    {
        return (string) $this->id;
    }

    public function total(): int
    {
        return $this->unitPrice * $this->quantity;
    }

    public function compareTotal(): ?int
    {
        if ($this->compareAtPrice === null || $this->compareAtPrice <= $this->unitPrice) {
            return null;
        }

        return $this->compareAtPrice * $this->quantity;
    }

    /**
     * The most the stepper allows: ten (or the line's own quantity when a
     * corporate order holds more), never more than what is left in stock;
     * one for a set's product (box_set).
     */
    public function maxQuantity(): int
    {
        if (filled($this->options['box']['id'] ?? null)) {
            return 1;
        }

        $top = max(10, $this->quantity);

        if ($this->stock === null) {
            return $top;
        }

        return max(1, min($top, $this->stock));
    }

    /** Stock is down to what the line already holds: “+” is off and the line says so. */
    public function atStockLimit(): bool
    {
        return $this->stock !== null && $this->stock < 10 && $this->quantity >= $this->stock;
    }

    /** The price fell while the line was in the cart (the line keeps the price it was added at). */
    public function priceDropped(): bool
    {
        return ! $this->inSet && $this->addedPrice !== null && $this->addedPrice > $this->unitPrice;
    }

    /**
     * A code applies to the line: not a gift card, not already reduced (a
     * sale price, the subscription or the set discount; codes do not stack on them).
     */
    public function isDiscountable(): bool
    {
        return ! $this->isGiftCard && ! $this->onSale && ! $this->inSet && $this->subscriptionInterval === null;
    }

    /** Goes in the parcel: neither a gift card nor a ticket (both are sent by e-mail). */
    public function isPhysical(): bool
    {
        return ! $this->isGiftCard && ! $this->isTicket;
    }

    /** Counts toward points paid and points earned (a gift card line does not). */
    public function earnsPoints(): bool
    {
        return ! $this->isGiftCard;
    }
}
