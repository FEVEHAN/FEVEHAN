@props(['events' => [], 'flash' => false])
{{--
    Shopping events for Google Analytics 4 (js/enhance.js, section 7b):
    a JSON list the script sends once, only while analytics consent stands.
    Without a measurement id nothing is written. flash: the layout's own
    call also carries the events the last request left for this page
    (Ga4::flash: sign_up, login, generate_lead, stock_alert_signup).
--}}
@php
    $events = array_values(array_merge($events, $flash ? \App\Domain\Analytics\Ga4::pullFlashed() : []));
@endphp
@if (filled(config('shop.ga4')) && $events !== [])
<script type="application/json" data-ga-events>{{ new \Illuminate\Support\HtmlString(json_encode($events, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)) }}</script>
@endif
