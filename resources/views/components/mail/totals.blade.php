@props(['order', 'before' => []])
{{--
    The order's amounts (order-confirmation, payment-link): subtotal, then
    only the lines that apply (coupon, points, transfer discount, shipping,
    cash on delivery, gift wrap, gift card), then what is paid. before:
    rows above the amounts (the order number).
--}}
@php
    $rows = [...$before, [__('Ara Toplam'), money($order->subtotal)]];

    if ($order->discount_total > 0) {
        $rows[] = [filled($order->coupon_code) ? __('İndirim (:code)', ['code' => $order->coupon_code]) : __('İndirim'), '−'.money($order->discount_total)];
    }

    if ($order->points_value > 0) {
        $rows[] = [__('Puan İndirimi'), '−'.money($order->points_value)];
    }

    if ($order->transfer_discount > 0) {
        $rows[] = [__('Havale İndirimi (:percent)', ['percent' => percent(config('shop.transfer_rate'))]), '−'.money($order->transfer_discount)];
    }

    $rows[] = [__('Kargo'), $order->shipping_total > 0 ? money($order->shipping_total) : __('Ücretsiz')];

    if ($order->cod_fee > 0) {
        $rows[] = [__('Kapıda Ödeme'), money($order->cod_fee)];
    }

    if ($order->gift_wrap) {
        $rows[] = [__('Hediye Paketi'), $order->gift_wrap_total > 0 ? money($order->gift_wrap_total) : __('Ücretsiz')];
    }

    if ($order->gift_card_total > 0) {
        $rows[] = [__('Hediye Kartı'), '−'.money($order->gift_card_total)];
    }
@endphp
<x-mail.rows :rows="$rows" :total="[__('Toplam'), money($order->payable_amount)]" />
