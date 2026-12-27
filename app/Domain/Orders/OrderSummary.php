<?php

namespace App\Domain\Orders;

use App\Enums\PaymentMethod;
use App\Models\Order;

/**
 * A placed order's summary rows for <x-totals> (pages_checkout.py ›
 * summary_rows): what was taken off, what was added by the payment
 * chosen, the gift card part and the total left to the payment method. The
 * confirmation, the payment link, the payment-failed page and the
 * account's order page share it.
 */
final class OrderSummary
{
    /** The order's total as the lists write it: “1.790,00 TL”, or that a gift card paid all of it. */
    public static function total(Order $order): string
    {
        return (int) $order->payable_amount === 0 && (int) $order->gift_card_total > 0
            ? __('Hediye kartıyla ödendi')
            : money((int) $order->payable_amount);
    }

    /**
     * @param  bool  $invoice  the invoice's rows: a gift card is a way of paying, not a discount, so the total holds it
     * @return list<array{label: string, value: string, kind: string|null, tag?: string|null}>
     */
    public static function rows(Order $order, bool $invoice = false): array
    {
        $free = __('Ücretsiz');
        $rows = [['label' => __('Ara Toplam'), 'value' => money((int) $order->subtotal), 'kind' => null]];

        if ((int) $order->discount_total > 0) {
            $rows[] = ['label' => __('İndirim'), 'value' => '−'.money((int) $order->discount_total), 'kind' => 'discount', 'tag' => $order->coupon_code];
        }

        if ((int) $order->points_value > 0) {
            $rows[] = ['label' => __('Puan İndirimi'), 'value' => '−'.money((int) $order->points_value), 'kind' => 'discount'];
        }

        if ((int) $order->transfer_discount > 0) {
            $rows[] = ['label' => __('Havale İndirimi (:rate)', ['rate' => percent((int) config('shop.transfer_rate'))]), 'value' => '−'.money((int) $order->transfer_discount), 'kind' => 'discount'];
        }

        if ($order->carrier !== null || (int) $order->shipping_total > 0) {
            $rows[] = ['label' => __('Kargo'), 'value' => (int) $order->shipping_total > 0 ? money((int) $order->shipping_total) : $free, 'kind' => null];
        }

        if ($order->gift_wrap || (int) $order->gift_wrap_total > 0) {
            $rows[] = ['label' => __('Hediye Paketi'), 'value' => (int) $order->gift_wrap_total > 0 ? money((int) $order->gift_wrap_total) : $free, 'kind' => null];
        }

        if ((int) $order->getAttribute('installment_fee') > 0) {
            $rows[] = ['label' => __('Vade Farkı'), 'value' => money((int) $order->getAttribute('installment_fee')), 'kind' => null];
        }

        if ((int) $order->cod_fee > 0 && $order->payment_method === PaymentMethod::CashOnDelivery) {
            $rows[] = ['label' => __('Kapıda Ödeme Hizmet Bedeli'), 'value' => money((int) $order->cod_fee), 'kind' => null];
        }

        if (! $invoice && (int) $order->gift_card_total > 0) {
            $rows[] = ['label' => __('Hediye Kartı'), 'value' => '−'.money((int) $order->gift_card_total), 'kind' => 'discount'];
        }

        $rows[] = ['label' => __('Toplam'), 'value' => money((int) ($invoice ? $order->grand_total : $order->payable_amount)), 'kind' => 'total'];

        return $rows;
    }
}
