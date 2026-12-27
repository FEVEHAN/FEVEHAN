{{--
    System status (design-system/src/pages_services.py › system_status;
    decision 0097): the notice while a service is not working, then one board
    (every service, what it covers, its state now and thirty days of bars),
    open incidents and planned maintenance side by side, past incidents.
    Data: App\Domain\Status\StatusBoard (the panel's `status` setting and live
    checks); a part without data shows a short empty state in its place.
--}}
@php
    $pageTitle = ($record ?? null)?->title ?: __('Sistem Durumu');
    $days = number_text(\App\Domain\Status\StatusBoard::DAYS);
@endphp
<x-layouts.store :title="$pageTitle" :description="($record ?? null)?->description ?: __('Web sitesi, ödeme, kargo takibi, e-posta ve canlı desteğin şu anki durumu, son 30 günü ve son olaylar.')" current="explore" support>
<x-page-header :title="$pageTitle" :description="__('Sitenin, ödemenin, kargo takibinin ve bildirimlerin şu anki durumu ve son 30 günü.')" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Yardım'), route('help')], [$pageTitle, null]]" />
<div class="container stack stack--xl">
@if ($notice)
<x-alert :kind="$notice['kind']" :title="$notice['title']" role="status">{{ $notice['text'] }}</x-alert>
@endif
<section class="stack stack--md" aria-labelledby="ss-board"><div class="stack stack--xs"><h2 class="title-md" id="ss-board">{{ __('Servisler') }}</h2></div><x-status-board :services="$services" /><p class="cluster text-sm text-secondary"><x-status tone="success">{{ __('Sorunsuz') }}</x-status><x-status tone="warning">{{ __('Kısmi sorun ya da gecikme') }}</x-status><x-status tone="danger">{{ __('Kesinti') }}</x-status></p></section>
<div class="grid grid--2">
<section class="stack stack--md" aria-labelledby="ss-open"><div class="stack stack--xs"><h2 class="title-md" id="ss-open">{{ count($openIncidents) > 1 ? __('Açık Olaylar') : __('Açık Olay') }}</h2></div>
@forelse ($openIncidents as $incident)
@include('pages.content.programs.incident', ['incident' => $incident])
@empty
<div class="card card--subtle"><x-empty-state icon="verified" tone="success" heading="h3" compact :title="__('Açık Olay Yok')">{{ __('Şu anda üzerinde çalıştığımız bir sorun yok.') }}</x-empty-state></div>
@endforelse
</section>
<section class="stack stack--md" aria-labelledby="ss-planned"><div class="stack stack--xs"><h2 class="title-md" id="ss-planned">{{ __('Planlı Bakım') }}</h2></div>
@forelse ($maintenance as $window)
<article class="card stack stack--md" aria-labelledby="{{ $window->id }}"><div class="cluster cluster--between"><h3 class="title-sm" id="{{ $window->id }}">{{ $window->title }}</h3><x-badge :variant="$window->tone()">{{ $window->label() }}</x-badge></div><p class="text-sm text-secondary">{{ $window->when() }}</p>@if ($window->text !== '')<p>{{ $window->text }}</p>@endif
</article>
@empty
<div class="card card--subtle"><x-empty-state icon="calendar" heading="h3" compact :title="__('Planlı Bakım Yok')">{{ __('Bakım planlandığında burada önceden duyururuz.') }}</x-empty-state></div>
@endforelse
</section>
</div>
<section class="stack stack--md" aria-labelledby="ss-history"><div class="stack stack--xs"><h2 class="title-md" id="ss-history">{{ __('Son Olaylar') }}</h2></div>
@forelse ($pastIncidents as $incident)
@include('pages.content.programs.incident', ['incident' => $incident])
@empty
<div class="card card--subtle"><x-empty-state icon="clock" heading="h3" compact :title="trans_choice('{1} Son :days Günde Olay Yok|[0,*] Son :days Günde Olay Yok', \App\Domain\Status\StatusBoard::DAYS, ['days' => $days])">{{ trans_choice('{1} Çözülen olaylar :days gün boyunca burada kalır.|[0,*] Çözülen olaylar :days gün boyunca burada kalır.', \App\Domain\Status\StatusBoard::DAYS, ['days' => $days]) }}</x-empty-state></div>
@endforelse
</section>
</div>
</x-layouts.store>
