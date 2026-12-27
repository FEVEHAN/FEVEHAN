<?php

namespace App\Domain\Product;

use App\Domain\Catalog\CategoryListing;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Review;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * The product's structured data (pages_shop.py › product_ld), the same on
 * every product page: name, code, description, photos, brand, the score,
 * the offer with its availability (and the day it starts for a pre-order
 * or a coming product), shipping (free over the threshold) and the return
 * policy; the reviews shown on the page. The breadcrumb's BreadcrumbList is
 * written by x-breadcrumb.
 */
class ProductSchema
{
    /**
     * @param  Collection<int, Review>  $reviews
     * @return array<string, mixed>
     */
    public function product(Product $product, ProductState $state, Collection $reviews): array
    {
        $variant = $product->defaultVariant();
        $price = (int) ($variant?->price ?? 0);
        $freeShipping = (int) config('shop.free_shipping');
        $starts = in_array($state, [ProductState::Preorder, ProductState::Upcoming], true) ? $product->available_at?->toDateString() : null;

        $offer = array_filter([
            '@type' => 'Offer',
            'priceCurrency' => 'TRY',
            'price' => $this->amount($price),
            'priceSpecification' => $this->strikethrough($variant?->compare_at_price, $price),
            'availability' => $state->schemaAvailability(),
            'availabilityStarts' => $starts,
            'url' => $this->absolute($product->url),
            'shippingDetails' => [
                '@type' => 'OfferShippingDetails',
                'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'TR'],
                'shippingRate' => [
                    '@type' => 'MonetaryAmount',
                    'value' => $price >= $freeShipping ? '0.00' : $this->amount((int) config('shop.shipping_fee')),
                    'currency' => 'TRY',
                ],
                'deliveryTime' => [
                    '@type' => 'ShippingDeliveryTime',
                    'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => 0, 'maxValue' => 1, 'unitCode' => 'DAY'],
                    'transitTime' => ['@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 3, 'unitCode' => 'DAY'],
                ],
            ],
            'hasMerchantReturnPolicy' => self::returnPolicy(),
        ], fn ($value): bool => $value !== null);

        $sizes = $product->variants->count() > 1;

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => $sizes ? 'ProductGroup' : 'Product',
            'productGroupID' => $sizes ? (string) $product->slug : null,
            'variesBy' => $sizes ? ['https://schema.org/size'] : null,
            'hasVariant' => $sizes ? $this->variants($product, $state, $offer) : null,
            'name' => $product->name,
            'sku' => $sizes ? null : $variant?->sku,
            'description' => $product->summary_text ?: null,
            'image' => $product->images->map(fn (ProductImage $image): string => $image->publicUrl())->values()->all() ?: null,
            'brand' => ['@type' => 'Brand', 'name' => config('shop.brand')],
            'aggregateRating' => $product->rating_count > 0 ? [
                '@type' => 'AggregateRating',
                'ratingValue' => round((float) $product->rating_avg, 1),
                'reviewCount' => (int) $product->rating_count,
            ] : null,
            'review' => $reviews->isNotEmpty() ? $reviews->take(3)->map(fn (Review $review): array => array_filter([
                '@type' => 'Review',
                'author' => ['@type' => 'Person', 'name' => (string) $review->author_name],
                'datePublished' => $review->published_at?->toDateString(),
                'name' => $review->title,
                'reviewBody' => $review->body,
                'reviewRating' => ['@type' => 'Rating', 'ratingValue' => (int) $review->rating, 'bestRating' => 5],
            ], fn ($value): bool => filled($value)))->values()->all() : null,
            'offers' => $sizes ? null : $offer,
        ], fn ($value): bool => $value !== null);
    }

    /**
     * Each size of a product that has several: its own SKU, size and offer
     * (the group carries the photos, the brand and the reviews).
     *
     * @param  array<string, mixed>  $offer  the default size's offer: shipping and returns are shared
     * @return list<array<string, mixed>>
     */
    private function variants(Product $product, ProductState $state, array $offer): array
    {
        return $product->variants->map(function ($variant) use ($product, $state, $offer): array {
            $soldOut = $variant->is_sold_out && $state === ProductState::Available;

            return array_filter([
                '@type' => 'Product',
                'sku' => $variant->sku,
                'name' => $product->name.' · '.$variant->label,
                'size' => $variant->name,
                'offers' => array_filter(array_replace($offer, [
                    'price' => $this->amount((int) $variant->price),
                    'priceSpecification' => $this->strikethrough($variant->compare_at_price, (int) $variant->price),
                    'availability' => $soldOut ? 'https://schema.org/OutOfStock' : $state->schemaAvailability(),
                ]), fn ($value): bool => $value !== null),
            ], fn ($value): bool => filled($value));
        })->values()->all();
    }

    /**
     * The price before the discount, as Google's strikethrough price: only
     * when the size is really cheaper than it was.
     *
     * @return array<string, string>|null
     */
    private function strikethrough(?int $was, int $price): ?array
    {
        if ($was === null || $was <= $price) {
            return null;
        }

        return [
            '@type' => 'UnitPriceSpecification',
            'priceType' => 'https://schema.org/StrikethroughPrice',
            'price' => $this->amount($was),
            'priceCurrency' => 'TRY',
        ];
    }

    /**
     * Open Graph's product properties beside og:type "product" (the shell
     * writes the title, description and address): the first photo, the
     * price and whether it can be bought.
     *
     * @return array<string, string>
     */
    public function openGraph(Product $product, ProductState $state): array
    {
        $image = $product->images->first();

        return array_filter([
            'og:image' => $image instanceof ProductImage ? $image->publicUrl(1200) : null,
            'product:price:amount' => $this->amount((int) ($product->defaultVariant()?->price ?? 0)),
            'product:price:currency' => 'TRY',
            'product:availability' => match ($state) {
                ProductState::SoldOut, ProductState::Upcoming => 'out of stock',
                ProductState::Discontinued => 'discontinued',
                ProductState::Preorder => 'preorder',
                default => 'in stock',
            },
        ], fn (?string $value): bool => $value !== null);
    }

    /**
     * The digital gift card: one offer over the range of amounts.
     *
     * @return array<string, mixed>
     */
    public function giftCard(Product $product): array
    {
        $limits = (array) config('shop.gift_card');

        return [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'description' => trans_choice('{1} E-postayla gönderilen dijital hediye kartı: :range, :years yıl geçerli.|[0,*] E-postayla gönderilen dijital hediye kartı: :range, :years yıl geçerli.', (int) $limits['years'], [
                'range' => CategoryListing::range(intdiv((int) $limits['min'], 100), intdiv((int) $limits['max'], 100)),
                'years' => (int) $limits['years'],
            ]),
            'brand' => ['@type' => 'Brand', 'name' => config('shop.brand')],
            'offers' => [
                '@type' => 'AggregateOffer',
                'priceCurrency' => 'TRY',
                'lowPrice' => $this->amount((int) $limits['min']),
                'highPrice' => $this->amount((int) $limits['max']),
                'offerCount' => max(1, count(GiftCardOptions::make()->amounts)),
                'availability' => 'https://schema.org/InStock',
            ],
        ];
    }

    /**
     * Questions and answers as FAQPage.
     *
     * @param  list<array{0: string, 1: string|HtmlString}>  $questions
     * @return array<string, mixed>
     */
    public function faq(array $questions): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $faq): array => [
                '@type' => 'Question',
                'name' => $faq[0],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => html_entity_decode(strip_tags((string) $faq[1]), ENT_QUOTES | ENT_HTML5)],
            ], $questions),
        ];
    }

    /**
     * The shop's return policy (an offer's and the Organization's): 14 days,
     * by post, and the return shipping is always free (decision 0151,
     * 20-legal-and-compliance.md).
     *
     * @return array<string, mixed>
     */
    public static function returnPolicy(): array
    {
        return [
            '@type' => 'MerchantReturnPolicy',
            'applicableCountry' => 'TR',
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays' => (int) config('shop.return_days', 14),
            'returnMethod' => 'https://schema.org/ReturnByMail',
            'returnFees' => 'https://schema.org/FreeReturn',
        ];
    }

    /**
     * The shop's delivery service for the Organization: the fee under the
     * free-shipping threshold, free above it, to all of Türkiye.
     *
     * @return array<string, mixed>
     */
    public static function shippingService(): array
    {
        $destination = ['@type' => 'DefinedRegion', 'addressCountry' => 'TR'];
        $amount = fn (int $kurus): string => number_format($kurus / 100, 2, '.', '');
        $free = (int) config('shop.free_shipping');

        return [
            '@type' => 'ShippingService',
            'name' => __('Kargo'),
            'fulfillmentType' => 'https://schema.org/FulfillmentTypeDelivery',
            'shippingConditions' => [
                [
                    '@type' => 'ShippingConditions',
                    'shippingDestination' => $destination,
                    'orderValue' => ['@type' => 'MonetaryAmount', 'minValue' => $amount($free), 'currency' => 'TRY'],
                    'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => '0.00', 'currency' => 'TRY'],
                ],
                [
                    '@type' => 'ShippingConditions',
                    'shippingDestination' => $destination,
                    'orderValue' => ['@type' => 'MonetaryAmount', 'maxValue' => $amount(max(0, $free - 1)), 'currency' => 'TRY'],
                    'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => $amount((int) config('shop.shipping_fee')), 'currency' => 'TRY'],
                ],
            ],
        ];
    }

    /** Kuruş as the decimal schema.org wants: 125000 → "1250.00". */
    private function amount(int $kurus): string
    {
        return number_format($kurus / 100, 2, '.', '');
    }

    /** A photo's address on the canonical host. */
    private function absolute(string $url): string
    {
        return str_starts_with($url, (string) config('shop.url')) ? $url : shop_url((string) parse_url($url, PHP_URL_PATH));
    }
}
