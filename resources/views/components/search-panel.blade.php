@props([
    'action' => null,
    'name' => 'q',
    'value' => null,
    'index' => null,
    'script' => null,
    'groups' => [],
    'idle' => [],
    'recent' => [],
    'trends' => null,
    'shortcuts' => null,
])
@php
    /*
     * Search suggestions (35-component-api.md › Search Suggestions;
     * pages_shop.py › search_page, decision 0130): the search page's live
     * search. The field answers as the shopper types: products (picture,
     * what it is, price; found by a note, the note is said), notes,
     * categories, articles and help, each group with its count, and the way
     * to every result. search.js redraws the groups from the same index as
     * the palette (data-search-live, loaded once: data-search-script);
     * Livewire may send the same markup instead (the default slot, with
     * wire:model.live.debounce.300ms on the component: it goes to the field).
     * Without JavaScript the form goes to `action`.
     * groups: what the server found for `value`: ['kind', 'label', 'count',
     * 'items' => index items (k, t, m, e, u, n notes, v "shape tone" or i
     * image)]. idle: products for the empty field ("Çok Satanlar"). recent:
     * the customer's recent searches (this device adds its own). trends:
     * this week's most searched (config shop.popular_searches). shortcuts:
     * [label, icon, url] rows.
     */
    $action ??= route('search');
    $value ??= (string) request($name, '');
    $index ??= route('search-index');
    $script ??= \Illuminate\Support\Facades\Vite::asset('resources/js/modules/search.js');
    $trends ??= array_map(fn (string $text): string => __($text), (array) config('shop.popular_searches', []));
    $shortcuts ??= [
        [__('Sipariş Takibi'), 'truck', route('order-tracking')],
        [__('Kargo ve İade'), 'return', route('shipping-returns')],
        [__('Hediye Kartı Bakiyesi'), 'gift', route('gift-card-balance')],
        [__('Yardım Merkezi'), 'help', route('help')],
    ];
    $searchUrl = fn (string $text): string => route('search', [$name => app()->getLocale() === 'tr' ? tr_lower($text) : mb_strtolower($text)]);
    $fieldBinding = $attributes->whereStartsWith(['wire:model', 'x-model']);
    $groups = collect($groups);
    $total = $groups->sum(fn ($group) => (int) data_get($group, 'count', count(data_get($group, 'items', []))));
    $kindIcons = ['note' => 'leaf', 'article' => 'book', 'help' => 'help', 'collection' => 'grid'];

    // Marks the word starts the query matches, with Turkish folding (as
    // search.js highlight()): "Sed" marks "Sed" in "Sedir". Escaped first.
    $fold = fn (string $text): string => strtr(tr_lower($text), ['ı' => 'i', 'ç' => 'c', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'â' => 'a', 'î' => 'i', 'û' => 'u', 'é' => 'e']);
    $mark = function (?string $text, string $query) use ($fold): \Illuminate\Support\HtmlString {
        $text = (string) $text;
        $folded = $fold($text);
        $words = array_filter(preg_split('/[^a-z0-9]+/', $fold($query)) ?: []);

        if ($words === [] || mb_strlen($folded) !== mb_strlen($text)) {
            return new \Illuminate\Support\HtmlString(e($text));
        }

        $spans = [];

        foreach ($words as $word) {
            preg_match_all('/(?:^|[^a-z0-9])('.preg_quote($word, '/').')/u', $folded, $found, PREG_OFFSET_CAPTURE);

            foreach ($found[1] as [$match, $offset]) {
                $start = mb_strlen(substr($folded, 0, $offset));
                $spans[] = [$start, $start + mb_strlen($match)];
            }
        }

        sort($spans);
        [$html, $at] = ['', 0];

        foreach ($spans as [$start, $end]) {
            if ($start < $at) {
                continue;
            }

            $html .= e(mb_substr($text, $at, $start - $at)).'<mark>'.e(mb_substr($text, $start, $end - $start)).'</mark>';
            $at = $end;
        }

        return new \Illuminate\Support\HtmlString($html.e(mb_substr($text, $at)));
    };
    $idleItems = collect($idle)->map(fn ($product) => [
        'k' => 'product',
        't' => $product->name,
        'm' => collect([$product->kind_label ?? null, $product->size_label ?? null])->filter()->implode(' · '),
        'e' => money((int) $product->price),
        'u' => $product->url,
        'v' => trim(($product->shape ?? '').' '.($product->tone ?? '')),
    ])->all();
    $rows = function (array $items, string $query) use ($mark, $kindIcons): array {
        return array_map(function ($item) use ($mark, $query, $kindIcons) {
            $title = $mark(data_get($item, 't'), $query);
            $notes = filled(data_get($item, 'n')) && ! str_contains((string) $title, '<mark>') ? $mark(data_get($item, 'n'), $query) : null;
            [$shape, $tone] = array_pad(explode(' ', (string) data_get($item, 'v', ''), 2), 2, null);

            return [
                'url' => data_get($item, 'u'),
                'title' => $title,
                'meta' => data_get($item, 'm'),
                'end' => data_get($item, 'e'),
                'why' => $notes && str_contains((string) $notes, '<mark>') ? $notes : null,
                'shape' => $shape ?: null,
                'tone' => $tone,
                'image' => data_get($item, 'i'),
                'icon' => $kindIcons[data_get($item, 'k')] ?? 'search',
            ];
        }, $items);
    };
@endphp
<div {{ $attributes->whereDoesntStartWith(['wire:model', 'x-model'])->class(['search-page']) }} data-search-live="{{ $index }}" data-search-script="{{ $script }}">
    <div class="search-page__main">
        <form class="search-form" action="{{ $action }}" role="search"><label class="visually-hidden" for="q">{{ __('Mağazada Ara') }}</label><div class="input-group"><x-icon name="search" class="input-group__icon" /><input class="input" id="q" name="{{ $name }}" type="search" value="{{ $value }}" placeholder="{{ __('Mum, tütsü ya da nota ara') }}" autocomplete="off" enterkeyhint="search" aria-controls="search-live" aria-describedby="search-hint"@if ($fieldBinding->isNotEmpty()) {{ $fieldBinding }}@endif><button class="icon-button icon-button--sm input-group__action" type="button" data-clear aria-label="{{ __('Aramayı temizle') }}"><x-icon name="close" size="sm" /></button></div><x-button variant="primary" type="submit">{{ __('Ara') }}</x-button></form>
        <p class="visually-hidden" id="search-hint">{{ __('Siz yazdıkça sonuçlar alanın altında güncellenir.') }}</p>
        <div class="search-page__results" id="search-live">
            @if ($slot->isNotEmpty())
                {{ $slot }}
            @elseif ($value !== '' && $groups->isNotEmpty())
                <p class="search-page__summary" data-search-summary>{{ __('“:query” için :count sonuç', ['query' => $value, 'count' => number_text($total)]) }}</p>
                <div class="search-page__groups" data-search-groups>
                    @foreach ($groups as $group)
                        @php($kind = data_get($group, 'kind'))
                        <section class="search-group" aria-labelledby="sl-{{ $kind }}"><h2 class="search-group__title" id="sl-{{ $kind }}">{{ data_get($group, 'label') }} <span class="search-group__count">{{ number_text((int) data_get($group, 'count', count(data_get($group, 'items', [])))) }}</span></h2><ul class="search-group__list" role="list">@foreach ($rows((array) data_get($group, 'items', []), $value) as $row)<x-search-panel.row :row="$row" />@endforeach
</ul></section>
                    @endforeach
                </div>
                <x-button :href="$searchUrl($value)" icon-end="arrow-right" class="search-page__all" data-search-all>{{ (int) $total === 1 ? __('“:query” İçin Sonucu Gör', ['query' => $value]) : trans_choice('{1} “:query” İçin :count Sonucun Tümünü Gör|[0,*] “:query” İçin :count Sonucun Tümünü Gör', (int) $total, ['query' => $value, 'count' => number_text($total)]) }}</x-button>
            @elseif ($value === '')
                {{-- The live script writes into these; the empty field has no results to draw yet. --}}
                <p class="search-page__summary" data-search-summary hidden></p>
                <div class="search-page__groups" data-search-groups></div>
                <x-button :href="$searchUrl($value)" icon-end="arrow-right" class="search-page__all" data-search-all hidden></x-button>
            @endif
            @if ($idleItems !== [])
                <template data-search-idle><section class="search-group" aria-labelledby="sl-trending"><h2 class="search-group__title" id="sl-trending">{{ __('Çok Satanlar') }} <span class="search-group__count">{{ count($idleItems) }}</span></h2><ul class="search-group__list" role="list">@foreach ($rows($idleItems, '') as $row)<x-search-panel.row :row="$row" />@endforeach
</ul></section></template>
            @endif
            <p class="visually-hidden" role="status" data-search-status></p>
        </div>
    </div>
    <aside class="search-page__aside" aria-label="{{ __('Aramaya yardımcı olanlar') }}">
        <section class="search-group" aria-labelledby="sa-recent" data-search-recent><div class="search-group__head"><h2 class="search-group__title" id="sa-recent">{{ __('Son Aramalarınız') }}</h2><form action="{{ route('search.clear') }}" method="post" data-search-clear>@csrf<x-button variant="tertiary" size="sm" type="submit" name="clear_recent" value="1">{{ tagged(__('Temizle<0>: Son Aramalarınız</0>'), ['<span class="visually-hidden">']) }}</x-button></form></div><ul class="chip-list" role="list" data-search-recent-list>@foreach ($recent as $text)<li><a class="chip" href="{{ $searchUrl($text) }}"><x-icon name="history" size="sm" />{{ \App\Domain\Catalog\SearchText::display($text) }}</a></li>@endforeach
</ul></section>
        @if ($trends !== [])
            <section class="search-group" aria-labelledby="sa-trends"><h2 class="search-group__title" id="sa-trends">{{ __('Bu Hafta En Çok Arananlar') }}</h2><ol class="search-trends" role="list">@foreach ($trends as $text)<li><a class="search-trends__item" href="{{ $searchUrl($text) }}">{{ \App\Domain\Catalog\SearchText::display($text) }}</a></li>@endforeach
</ol></section>
        @endif
        <section class="search-group" aria-labelledby="sa-links"><h2 class="search-group__title" id="sa-links">{{ __('Hızlı Erişim') }}</h2><ul class="search-group__list" role="list">@foreach ($shortcuts as [$label, $icon, $url])<li><a class="search-option" href="{{ $url }}"><x-icon :name="$icon" class="search-option__icon" /><span class="search-option__text"><span class="search-option__title">{{ $label }}</span></span></a></li>@endforeach
</ul></section>
        <section class="card stack stack--sm" aria-labelledby="sa-finder"><h2 class="title-sm cluster cluster--xs" id="sa-finder"><span class="icon-well"><x-icon name="compass" /></span>{{ __('Adını Bilmiyor musunuz?') }}</h2><p class="text-secondary">{{ __('Beş soruda evinize ve zevkinize uyan üç kokuyu nedenleriyle önerelim; yaklaşık bir dakika.') }}</p><a class="link-arrow" href="{{ route('scent-finder') }}">{{ __('Koku Bulucuyu Dene') }}<x-icon name="arrow-right" size="sm" /></a></section>
    </aside>
</div>