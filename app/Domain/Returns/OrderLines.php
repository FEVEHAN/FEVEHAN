<?php

namespace App\Domain\Returns;

use App\Domain\Cart\CartLine;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * An order's lines as the pages draw them (<x-line-item :controls="false">):
 * the snapshot taken when the order was placed (name, size, unit price,
 * quantity) with today's picture and product link. A product no longer
 * on sale keeps its name without a link. Eager load items.product.images
 * and items.variant.
 */
class OrderLines
{
    /** @return Collection<int, CartLine> */
    public static function for(Order $order): Collection
    {
        return $order->items->map(fn (OrderItem $item): CartLine => self::line($item))->values();
    }

    public static function line(OrderItem $item): CartLine
    {
        $product = $item->product;
        $options = is_array($item->options) ? $item->options : [];

        return new CartLine(
            id: (int) $item->getKey(),
            productId: (int) $item->product_id,
            variantId: (int) $item->product_variant_id,
            name: (string) $item->name,
            url: self::url($product),
            variantLabel: self::variantLabel($item),
            quantity: (int) $item->quantity,
            unitPrice: (int) $item->unit_price,
            compareAtPrice: null,
            stock: null,
            addedPrice: null,
            onSale: false,
            giftWrap: (bool) ($options['gift_wrap'] ?? false),
            isGiftCard: $product?->type === ProductType::GiftCard,
            isTicket: $product?->type === ProductType::EventTicket,
            isPersonalized: ! empty($options['personalization']),
            subscriptionInterval: isset($options['subscription']) && is_int($options['subscription']) ? $options['subscription'] : null,
            shape: $product?->shape,
            tone: $product?->tone,
            image: $product?->relationLoaded('images') ? $product->images->first() : null,
            options: $options,
            product: $product,
            variant: $item->relationLoaded('variant') ? $item->variant : null,
        );
    }

    /** “Orta · 220 g” when the size is still the one sold, else the size as it was sold. */
    public static function variantLabel(OrderItem $item): string
    {
        $sold = (string) $item->variant_name;
        $variant = $item->relationLoaded('variant') ? $item->variant : null;

        if ($variant !== null && ($sold === '' || $variant->getTranslations('name') === $item->getTranslations('variant_name'))) {
            return (string) $variant->label;
        }

        return $sold;
    }

    /** The product page while the product is on sale; null otherwise (the name stays, unlinked). */
    public static function url(?Product $product): ?string
    {
        if ($product === null || $product->status !== ProductStatus::Active) {
            return null;
        }

        return $product->url;
    }
}
