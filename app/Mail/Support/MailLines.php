<?php

namespace App\Mail\Support;

use App\Models\CartItem;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\WishlistItem;
use Illuminate\Support\Str;

/**
 * Product lines of an e-mail (x-mail.order-lines; emails.py › items): a
 * 64 × 80 thumbnail (absolute address, alt="" beside the name), the name,
 * "size · quantity" and the line amount. Built in the mail's locale.
 *
 * @phpstan-type Line array{image: string, name: string, meta: string, price: string, url?: string}
 */
final class MailLines
{
    /**
     * Order lines from the order's snapshot (name and size as bought).
     *
     * @param  iterable<OrderItem>  $items
     * @param  (callable(OrderItem): int)|null  $quantity  units to show (a return or cancellation of part of a line)
     * @return list<Line>
     */
    public static function fromOrderItems(iterable $items, ?callable $quantity = null): array
    {
        $lines = [];

        foreach ($items as $item) {
            $units = $quantity !== null ? $quantity($item) : $item->quantity;
            $lines[] = self::line(
                $item->product,
                (string) $item->name,
                self::sizeLabel($item->variant, (string) $item->variant_name),
                $units,
                $item->unit_price * $units,
            );
        }

        return $lines;
    }

    /**
     * Cart lines at today's prices (abandoned-cart reminders).
     *
     * @param  iterable<CartItem>  $items
     * @return list<Line>
     */
    public static function fromCartItems(iterable $items): array
    {
        $lines = [];

        foreach ($items as $item) {
            $variant = $item->variant;
            $lines[] = self::line(
                $variant->product,
                (string) $variant->product->name,
                self::sizeLabel($variant, (string) $variant->name),
                $item->quantity,
                $item->line_total,
            );
        }

        return $lines;
    }

    /**
     * One product in one size (stock alerts, subscriptions, a product looked at).
     *
     * @return list<Line>
     */
    public static function fromVariant(ProductVariant $variant, int $quantity = 1, ?int $unitPrice = null): array
    {
        return [self::line(
            $variant->product,
            (string) $variant->product->name,
            self::sizeLabel($variant, (string) $variant->name),
            $quantity,
            ($unitPrice ?? $variant->price) * $quantity,
        )];
    }

    /**
     * Products to look at (a newsletter): the kind and today's price, the name linked.
     *
     * @param  iterable<Product>  $products
     * @return list<Line>
     */
    public static function fromProducts(iterable $products): array
    {
        $lines = [];

        foreach ($products as $product) {
            $lines[] = [
                /* The panel draws this one too, also where the shop's own domain is not up yet. */
                'image' => Str::replaceStart(shop_url(), rtrim(url('/'), '/').'/', self::image($product)),
                'name' => (string) $product->name,
                'meta' => (string) $product->kind_label,
                'price' => $product->price !== null ? money($product->price) : '',
                'url' => route('product', $product),
            ];
        }

        return $lines;
    }

    /**
     * Favourites that changed (favourites-update): what changed under the
     * linked name, today's price beside it.
     *
     * @param  iterable<WishlistItem>  $cheaper
     * @param  iterable<WishlistItem>  $restocked
     * @return list<Line>
     */
    public static function fromFavourites(iterable $cheaper, iterable $restocked): array
    {
        $line = function (WishlistItem $item, string $news): array {
            $variant = $item->variant ?? $item->product->defaultVariant();

            return [
                'image' => self::image($item->product),
                'name' => (string) $item->product->name,
                'meta' => implode(' · ', array_filter([$variant !== null ? self::sizeLabel($variant, (string) $variant->name) : '', $news], 'filled')),
                'price' => money((int) $item->currentPrice()),
                'url' => route('product', $item->product),
            ];
        };
        $lines = [];

        foreach ($cheaper as $item) {
            $lines[] = $line($item, __('eklediğinizde :amount', ['amount' => money($item->added_price)]));
        }

        foreach ($restocked as $item) {
            $lines[] = $line($item, __('yeniden stokta'));
        }

        return $lines;
    }

    /**
     * "Orta · 220 g" for a candle size, otherwise the size as bought ("100 ml").
     */
    public static function sizeLabel(?ProductVariant $variant, string $name): string
    {
        if ($variant !== null && isset(ProductVariant::SIZE_NAMES[$variant->size_code])) {
            return __(ProductVariant::SIZE_NAMES[$variant->size_code]).' · '.$name;
        }

        return $name;
    }

    /** The product's first photo as an absolute address (e-mail clients resolve no relative one). */
    public static function image(?Product $product): string
    {
        $image = $product?->images->sortBy('sort')->first();

        if ($image instanceof ProductImage) {
            return $image->publicUrl(320);
        }

        return shop_url('assets/media/'.($product?->translate('slug', 'tr') ?? 'urun').'-1.png');
    }

    /** @return Line */
    private static function line(?Product $product, string $name, string $size, int $quantity, int $amount): array
    {
        return [
            'image' => self::image($product),
            'name' => $name,
            'meta' => __(':size · :count adet', ['size' => $size, 'count' => $quantity]),
            'price' => money($amount),
        ];
    }
}
