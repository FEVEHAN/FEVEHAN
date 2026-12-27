@use('App\Mail\Support\MailStyle')
@php
    /*
     * A contract document attached to the order confirmation, or to the
     * e-mail about a product added to the order (added, its line) (Mesafeli
     * Sözleşmeler Yönetmeliği, madde 7: the pre-information form and the
     * agreement reach the buyer on a durable medium): one self-contained
     * HTML file, readable offline and printable, filled with the order.
     * Variables: $title, $order; the section "document" holds the text.
     */
    $address = $order->shipping_address ?? [];
    $buyer = trim(($order->billing_address['first_name'] ?? $address['first_name'] ?? '').' '.($order->billing_address['last_name'] ?? $address['last_name'] ?? ''));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} · {{ $order->number }}</title>
<style>
  /* The design system's legal text (.prose--legal): 16px / 24px, the regulation's "at least 12 pt"; headings at its title sizes, semibold. */
  body { margin: 0 auto; max-width: 720px; padding: 32px 20px; font-family: {{ MailStyle::FONT }}; font-size: 16px; line-height: 24px; font-weight: 400; color: {{ MailStyle::TEXT }}; }
  h1 { font-size: 20px; line-height: 28px; font-weight: 600; margin: 0 0 16px; }
  h2 { font-size: 17px; line-height: 24px; font-weight: 600; margin: 32px 0 8px; }
  h3 { font-size: 16px; line-height: 24px; font-weight: 600; margin: 24px 0 8px; }
  strong, b { font-weight: 600; }
  ul, ol { margin: 0 0 12px; padding-left: 20px; }
  p { margin: 0 0 12px; }
  .meta { color: {{ MailStyle::MUTED }}; }
  @media print { body { padding: 0; } }
</style>
</head>
<body>
<h1>{{ $title }}</h1>
<p class="meta">{{ labelled(__('Sipariş Numarası'), $order->number) }} · {{ labelled(__('Tarih'), date_text($order->placed_at ?? $order->created_at)) }}</p>
@if ($buyer !== '')
<p class="meta">{{ labelled(__ctx('contract', 'Alıcı'), $buyer) }}@if (filled($address['lines'] ?? null)), {{ implode(', ', $address['lines']) }}@endif</p>
@endif
@yield('document')
<p class="meta">{{ config('shop.company.legal') }} · {{ config('shop.company.address') }} · MERSİS {{ config('shop.company.mersis') }}</p>
</body>
</html>
