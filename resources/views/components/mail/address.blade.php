@props(['address' => []])
{{--
    A delivery address from the order's snapshot (orders.shipping_address):
    the name, then the two lines the site shows ("Caferağa Mah. Moda Cad.
    No.: 12 D.: 4", "Kadıköy / İstanbul"), one per line.
--}}
@php
    $lines = array_filter([
        trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? '')),
        ...($address['lines'] ?? []),
    ], fn ($line) => filled($line));
@endphp
<x-mail.paragraph>{{ new Illuminate\Support\HtmlString(implode('<br>', array_map(fn ($line) => e($line), $lines))) }}</x-mail.paragraph>
