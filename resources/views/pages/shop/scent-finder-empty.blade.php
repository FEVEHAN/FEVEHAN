@php
    /* The scent finder before any product has its scent details (ScentFinder::isReady()): no form that cannot be finished, the selection guide instead. */
    $lead = __('Size uyan kokuları beş soruda önereceğimiz bölümü hazırlıyoruz.');
@endphp
<x-layouts.store :title="__('Koku Bulucu')" :description="$lead" current="explore/finder">
<x-page-header :title="__('Koku Bulucu')" :description="$lead" :crumbs="[[__('Ana Sayfa'), route('home')], [__('Koku Bulucu'), null]]" />
<div class="container">
  <x-empty-state icon="compass" :title="__('Koku Bulucu Hazırlanıyor')">{{ __('Bu arada odanıza uygun kokuyu seçim rehberimizle bulabilirsiniz.') }}<x-slot:actions><x-button variant="primary" :href="route('selection-guide')">{{ __('Koku Seçim Rehberi') }}</x-button></x-slot:actions></x-empty-state>
</div>
</x-layouts.store>
