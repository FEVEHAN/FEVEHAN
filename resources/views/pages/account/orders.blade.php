{{--
    Siparişlerim (pages_account.orders, decision 0102): tabs by state, a
    search by number or product, every order with where it is and the one
    thing to do next.
--}}
@php
    $tabs = collect([
        'all' => __('Tümü'),
        'open' => __('Devam Eden'),
        'delivered' => __('Teslim Edilen'),
        'closed' => __('İade ve İptal'),
    ])->map(fn (string $label, string $key): array => [
        'label' => $label,
        'href' => route('orders', array_filter(['status' => $key === 'all' ? null : $key, 'q' => $search !== '' ? $search : null])),
        'count' => $counts[$key],
        'current' => $tab === $key,
    ])->values()->all();
@endphp
<x-layouts.account :title="__('Siparişlerim')" current="orders" :description="__('Siparişlerinizin nerede olduğunu görün, faturanızı indirin, iade ya da iptal edin.')">
@include('pages.account.partials.flash')
              <x-tabs :label="__('Sipariş durumu')" :tabs="$tabs" />
              <form class="discount__form" action="{{ route('orders') }}" method="get" role="search">
@if ($tab !== 'all')
                <input type="hidden" name="status" value="{{ $tab }}">
@endif
                <x-field :label="__('Sipariş Ara')" name="q" id="or-q" type="search" :value="$search" :placeholder="__('Sipariş numarası ya da ürün adı')" autocomplete="off" enterkeyhint="search" />
                <x-button type="submit">{{ __('Ara') }}</x-button>
              </form>
@if ($orders->isEmpty())
              <x-empty-state icon="box" :title="$search !== '' ? __('Aramanıza Uyan Sipariş Yok') : __('Burada Sipariş Yok')">{{ $search !== '' ? __('Sipariş numarasını ya da ürün adını kontrol edin.') : __('Verdiğiniz siparişler burada, nerede olduklarıyla birlikte görünür.') }}<x-slot:actions><x-button :href="$search !== '' || $tab !== 'all' ? route('orders') : route('home')">{{ $search !== '' || $tab !== 'all' ? __('Bütün Siparişler') : __('Alışverişe Başla') }}</x-button></x-slot:actions></x-empty-state>
@else
              <ul class="stack stack--md" role="list">
@foreach ($orders as $order)
                <li><x-order-card :order="$order" /></li>
@endforeach
              </ul>
              <x-pagination :paginator="$orders" />
@endif
              <p class="text-sm text-secondary">{{ tagged(__('Üye olmadan aynı e-postayla verdiğiniz siparişler de burada. Bir siparişi göremiyorsanız <0>sipariş numarasıyla bulun</0> ya da <1>bize yazın</1>.'), ['<a href="'.e(route('order-tracking')).'">', '<a href="'.e(route('contact')).'">']) }}</p>
</x-layouts.account>
