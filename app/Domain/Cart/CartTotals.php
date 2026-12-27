<?php

namespace App\Domain\Cart;

/**
 * The cart's figures in one place (kuruş): what the summary, the drawer, the
 * free shipping meter and the checkout show, computed once by CartService.
 *
 * Order of deductions (docs/30-operations/50-loyalty.md › 3): the coupon,
 * then points (at most max_redeem_share of the product amount after the
 * coupon), then the gift card; shipping and gift wrapping are added after.
 */
final readonly class CartTotals
{
    /**
     * @param  'percent'|'amount'|'free_shipping'|null  $codeType  the coupon's kind
     * @param  string|null  $giftCardCode  the gift card applied with (or instead of) the coupon
     * @param  int  $giftCardBalance  what is left on it before this order (kuruş)
     * @param  bool  $ships  something in the cart is handed to a carrier (not gift cards and tickets only)
     * @param  bool  $shippingWaived  delivery is free whatever the amount: the member's tier, a free shipping code, nothing to ship
     */
    public function __construct(
        public int $count,
        public int $subtotal,
        public int $discount,
        public float $discountRate,
        public ?string $code,
        public ?string $codeType,
        public ?string $codeLabel,
        public int $pointsBalance,
        public int $pointsUsable,
        public int $pointsUsableValue,
        public int $pointsUsed,
        public int $pointsValue,
        public int $shipping,
        public bool $freeShipping,
        public int $giftWrap,
        public bool $hasGiftWrap,
        public int $giftCard,
        public int $total,
        public int $earnPoints,
        public int $threshold,
        public int $shippingFee,
        public ?string $giftCardCode = null,
        public int $giftCardBalance = 0,
        public bool $ships = true,
        public bool $shippingWaived = false,
    ) {}

    public static function empty(): self
    {
        return new self(
            count: 0, subtotal: 0, discount: 0, discountRate: 0.0, code: null, codeType: null, codeLabel: null,
            pointsBalance: 0, pointsUsable: 0, pointsUsableValue: 0, pointsUsed: 0, pointsValue: 0,
            shipping: 0, freeShipping: true, giftWrap: 0, hasGiftWrap: false, giftCard: 0, total: 0, earnPoints: 0,
            threshold: (int) config('shop.free_shipping'), shippingFee: (int) config('shop.shipping_fee'),
        );
    }

    public function isEmpty(): bool
    {
        return $this->count === 0;
    }

    /** The product amount after the coupon: what the free shipping meter and the points share count. */
    public function goods(): int
    {
        return $this->subtotal - $this->discount;
    }

    /** What is left to free shipping (0 once reached). */
    public function shippingRemaining(): int
    {
        return max(0, $this->threshold - $this->goods());
    }

    /**
     * The applied codes and what each does, for <x-discount-form :applied>:
     * [['code' => 'KIS15', 'label' => '%15 indirim'], ['code' => 'HK7Q-2M9X-4PLD', 'label' => 'Hediye kartı · 500,00 TL']].
     *
     * @return list<array{code: string, label: string}>
     */
    public function appliedCodes(): array
    {
        $codes = [];

        if ($this->code !== null) {
            $codes[] = ['code' => $this->code, 'label' => (string) $this->codeLabel];
        }

        if ($this->giftCardCode !== null) {
            $codes[] = ['code' => $this->giftCardCode, 'label' => __('Hediye kartı · :amount', ['amount' => money($this->giftCardBalance)])];
        }

        return $codes;
    }

    /**
     * Rows for <x-totals>. The cart (live: js/fields.js recounts the rows
     * marked data-cart-row as the quantities change) or the checkout (the
     * points, transfer, interest and cash on delivery rows wait hidden;
     * js/fields.js fills them as the payment changes, data-checkout-row).
     *
     * @return list<array{label: string, value: string, kind: string|null, tag?: string|null, attributes?: array<string, mixed>, value_attributes?: array<string, mixed>}>
     */
    public function rows(string $context = 'cart', bool $live = false): array
    {
        return $context === 'checkout' ? $this->checkoutRows($live) : $this->cartRows($live);
    }

    /**
     * @return list<array{label: string, value: string, kind: string|null, tag?: string|null, attributes?: array<string, mixed>, value_attributes?: array<string, mixed>}>
     */
    private function cartRows(bool $live): array
    {
        $mark = fn (string $key): array => $live ? ['data-cart-row' => $key] : [];

        $rows = [['label' => __('Ara Toplam'), 'value' => money($this->subtotal), 'kind' => null, 'attributes' => $mark('subtotal')]];

        if ($this->discount > 0) {
            $rows[] = ['label' => __('İndirim'), 'value' => '−'.money($this->discount), 'kind' => 'discount', 'tag' => $this->code, 'attributes' => $mark('discount')];
        }

        if ($this->pointsValue > 0) {
            $rows[] = ['label' => __('Puan İndirimi'), 'value' => '−'.money($this->pointsValue), 'kind' => 'discount', 'attributes' => $mark('points')];
        } elseif ($live) {
            $rows[] = ['label' => __('Puan İndirimi'), 'value' => '', 'kind' => 'discount', 'attributes' => ['data-cart-row' => 'points', 'hidden' => true]];
        }

        if ($this->giftCard > 0) {
            $rows[] = ['label' => __('Hediye Kartı'), 'value' => '−'.money($this->giftCard), 'kind' => 'discount'];
        }

        if ($this->ships) {
            $rows[] = ['label' => __('Kargo'), 'value' => $this->shipping === 0 ? __('Ücretsiz') : money($this->shipping), 'kind' => null, 'attributes' => $mark('shipping')];
        }

        if ($this->hasGiftWrap) {
            $rows[] = ['label' => __('Hediye Paketi'), 'value' => $this->giftWrap === 0 ? __('Ücretsiz') : money($this->giftWrap), 'kind' => null, 'attributes' => $mark('gift')];
        }

        $rows[] = ['label' => __('Toplam'), 'value' => money($this->total), 'kind' => 'total', 'value_attributes' => $live ? ['data-cart-total' => true] : []];

        return $rows;
    }

    /**
     * @return list<array{label: string, value: string, kind: string|null, tag?: string|null, attributes?: array<string, mixed>, value_attributes?: array<string, mixed>}>
     */
    private function checkoutRows(bool $live): array
    {
        $rows = [['label' => __('Ara Toplam'), 'value' => money($this->subtotal), 'kind' => null]];

        if ($this->discount > 0) {
            $rows[] = ['label' => __('İndirim'), 'value' => '−'.money($this->discount), 'kind' => 'discount', 'tag' => $this->code];
        }

        $transfer = __('Havale İndirimi (:rate)', ['rate' => percent((int) config('shop.transfer_rate'))]);

        if ($live) {
            $rows[] = $this->pointsValue > 0
                ? ['label' => __('Puan İndirimi'), 'value' => '−'.money($this->pointsValue), 'kind' => 'discount', 'attributes' => ['data-checkout-row' => 'points']]
                : ['label' => __('Puan İndirimi'), 'value' => '', 'kind' => 'discount', 'attributes' => ['data-checkout-row' => 'points', 'hidden' => true]];
            $rows[] = ['label' => $transfer, 'value' => '', 'kind' => 'discount', 'attributes' => ['data-checkout-row' => 'transfer', 'hidden' => true]];
        } elseif ($this->pointsValue > 0) {
            $rows[] = ['label' => __('Puan İndirimi'), 'value' => '−'.money($this->pointsValue), 'kind' => 'discount'];
        }

        if ($this->giftCard > 0) {
            $rows[] = ['label' => __('Hediye Kartı'), 'value' => '−'.money($this->giftCard), 'kind' => 'discount'];
        }

        if ($this->ships) {
            $rows[] = ['label' => __('Kargo'), 'value' => $this->shipping === 0 ? __('Ücretsiz') : money($this->shipping), 'kind' => null, 'value_attributes' => $live ? ['data-checkout-shipping' => true] : []];
        }

        if ($this->hasGiftWrap) {
            $rows[] = ['label' => __('Hediye Paketi'), 'value' => $this->giftWrap === 0 ? __('Ücretsiz') : money($this->giftWrap), 'kind' => null];
        }

        if ($live) {
            $rows[] = ['label' => __('Vade Farkı'), 'value' => '', 'kind' => null, 'attributes' => ['data-checkout-row' => 'interest', 'hidden' => true]];
            $rows[] = ['label' => __('Kapıda Ödeme Hizmet Bedeli'), 'value' => '', 'kind' => null, 'attributes' => ['data-checkout-row' => 'cod', 'hidden' => true]];
        }

        $rows[] = ['label' => __('Toplam'), 'value' => money($this->total), 'kind' => 'total', 'value_attributes' => $live ? ['data-checkout-total' => true] : []];

        return $rows;
    }
}
