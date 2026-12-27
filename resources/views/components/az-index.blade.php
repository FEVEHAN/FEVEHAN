{{--
    A–Z directory (scent notes). items: records with name and a link (url,
    or the route given with the record as its parameter); a family
    (['key' => 'woody', 'name' => 'Odunsu']) draws its colour dot, a plain
    meta its text. Sorted and grouped in the page's language: Turkish has
    Ç, Ğ, I, İ, Ö, Ş, Ü as letters of their own (Collator). An empty letter
    is not shown. Group ids (harf-{n}: the letter's place in the alphabet)
    are the targets of the page header's letter chips.
--}}@props([
    'items' => [],
    'route' => null,
])
@php
    $locale = app()->getLocale();
    $turkish = $locale === 'tr';
    $alphabet = mb_str_split($turkish ? 'abcçdefgğhıijklmnoöprsştuüvyz' : 'abcdefghijklmnopqrstuvwxyz');
    $collator = new \Collator(\App\Support\Localization\Locales::collation($locale));
    $letterOf = fn (string $name): string => $turkish
        ? tr_lower(mb_substr($name, 0, 1))
        : mb_strtolower(\Illuminate\Support\Str::ascii(mb_substr($name, 0, 1)));
    $upper = fn (string $letter): string => $turkish
        ? (['i' => 'İ', 'ı' => 'I'][$letter] ?? mb_strtoupper($letter))
        : mb_strtoupper($letter);
    $groups = collect($items)
        ->sort(fn ($a, $b): int => $collator->compare((string) data_get($a, 'name'), (string) data_get($b, 'name')))
        ->groupBy(fn ($item): string => $letterOf((string) data_get($item, 'name')))
        ->sortBy(fn ($group, string $letter): int => ($place = array_search($letter, $alphabet, true)) === false ? count($alphabet) : $place);
    $extra = 0;
@endphp
<div {{ $attributes->class(['az-index']) }}>@foreach ($groups as $letter => $group)
@php
    $place = array_search($letter, $alphabet, true);
    $id = 'harf-'.($place === false ? count($alphabet) + $extra++ : $place);
@endphp
<section class="az-group" aria-labelledby="{{ $id }}"><h3 class="az-group__letter" id="{{ $id }}" translate="no">{{ $upper($letter) }}</h3><ul class="az-group__list" role="list">@foreach ($group as $item)
@php
    $family = data_get($item, 'family') ?? data_get($item, 'scentFamily');
    $meta = $family ? data_get($family, 'name') : data_get($item, 'meta');
    $href = data_get($item, 'url') ?? route($route, $item);
@endphp
<li><a href="{{ $href }}">{{ data_get($item, 'name') }}</a>@if (filled($meta))<span @class(['az-group__meta', 'az-group__family' => $family, 'swatch--'.data_get($family, 'key') => $family])>{{ $meta }}</span>@endif</li>@endforeach</ul></section>@endforeach</div>