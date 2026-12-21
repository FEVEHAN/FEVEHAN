{{--
    Where an order (or a return, a subscription cycle) is, in four steps
    (pages_account.order_track). stage: the current step 0–3, 4 when
    delivered (Order: pending_payment 0, processing 1, shipped 2,
    delivered 4). labelled: an ordered list with the step names under the
    bar, the current step aria-current="step", the finished ones read with
    "Tamamlandı:"; otherwise one picture named "Dört adımdan N adım
    tamamlandı". labels: other steps (return: Talep Alındı, Kargoda,
    Kontrol Ediliyor, Para İadesi).
--}}@props([
    'stage' => 0,
    'labelled' => false,
    'labels' => null,
])
@php
    $stage = (int) $stage;
    $labels = array_values($labels ?? [__('Sipariş Alındı'), __('Hazırlanıyor'), __('Kargoda'), __('Teslim Edildi')]);
    $stateOf = fn (int $step): ?string => $step < $stage ? 'complete' : ($step === $stage ? 'current' : null);
    $current = new \Illuminate\Support\HtmlString(' aria-current="step"');
@endphp
@if ($labelled)
<ol {{ $attributes->class(['order-track', 'order-track--labelled']) }} role="list">@foreach ($labels as $step => $label)<li class="order-track__step"@if ($stateOf($step)) data-state="{{ $stateOf($step) }}"@endif{{ $stateOf($step) === 'current' ? $current : '' }}>@if ($stateOf($step) === 'complete'){{ tagged(__('<0>Tamamlandı: </0>:step', ['step' => $label]), ['<span class="visually-hidden">']) }}@else{{ $label }}@endif</li>@endforeach</ol>@else
<div {{ $attributes->class(['order-track']) }} role="img" aria-label="{{ __('Dört adımdan :count adım tamamlandı', ['count' => min($stage, 4)]) }}">@for ($step = 0; $step < 4; $step++)<span class="order-track__step"@if ($stateOf($step)) data-state="{{ $stateOf($step) }}"@endif></span>@endfor</div>@endif
