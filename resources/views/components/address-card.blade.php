{{--
    A saved address (ui.address_block): title and the "Varsayılan" tag, the
    name, the two screen lines (Address::lines()), the phone. actions:
    "Düzenle" (address-edit), "Varsayılan Yap" (POST addresses.default,
    name="make_default"; not on the default address, which then has no
    form) and "Sil", which opens <x-confirm-dialog id="delete-address-{id}">
    (the page puts it in its after slot). Each button says the address with
    hidden text ("Sil: İş Adresi"). Put the cards in .address-grid.
--}}@props([
    'address',
    'actions' => true,
])
@php
    $key = $address->getKey();
    $title = (string) $address->title;
    $isDefault = (bool) $address->is_default;
    $lines = array_filter((array) $address->lines(), 'filled');
    $digits = preg_replace('/\D+/', '', (string) $address->phone);
    $phone = str_starts_with((string) $address->phone, '+90') && strlen($digits) === 12
        ? '0'.substr($digits, 2, 3).' '.substr($digits, 5, 3).' '.substr($digits, 8, 2).' '.substr($digits, 10, 2)
        : (string) $address->phone;
    $phone = str_replace(' ', "\u{00A0}", $phone);
    $hidden = ['<span class="visually-hidden">'];
@endphp
<div {{ $attributes->class(['address-card']) }}><div class="address-card__header"><span>{{ $title }}</span>@if ($isDefault)<x-badge variant="outline">{{ __('Varsayılan') }}</x-badge>@endif</div><p class="address-card__lines">{{ $address->full_name }}<br>@foreach ($lines as $line){{ $line }}<br>@endforeach{{ $phone }}</p>@if ($actions)
@if ($isDefault)<div class="address-card__actions">@else<form class="address-card__actions" action="{{ route('addresses.default', $address) }}" method="post">@csrf
@endif<x-button variant="tertiary" size="sm" :href="route('address-edit', $address)">{{ tagged(__('Düzenle<0>: :title Adresi</0>', ['title' => $title]), $hidden) }}</x-button>@unless ($isDefault)<x-button variant="tertiary" size="sm" type="submit" name="make_default" :value="$key">{{ tagged(__('Varsayılan Yap<0>: :title Adresi</0>', ['title' => $title]), $hidden) }}</x-button>@endunless<x-button variant="tertiary" size="sm" command="show-modal" commandfor="delete-address-{{ $key }}">{{ tagged(__('Sil<0>: :title Adresi</0>', ['title' => $title]), $hidden) }}</x-button>@if ($isDefault)</div>@else</form>@endif
@endif</div>
