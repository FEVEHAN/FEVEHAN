@props([
    'notes',
])
@php
    /*
     * Scent notes (35-component-api.md › Scent Notes): top, heart and base
     * notes, each note linked to its own page when it has one.
     * notes: the product's ScentNote models (pivot tier top/heart/base,
     * pivot sort) or tiers given as [label, values] pairs / label => values,
     * values a sentence or a list of names ([name, url] or ['name', 'url']).
     * In a tier the first name keeps its capital, the rest are lower case:
     * "Bergamot, kakule".
     */
    $tierLabels = ['top' => __('Üst Notalar'), 'heart' => __('Orta Notalar'), 'base' => __('Alt Notalar')];
    $tierKeys = [0 => 'top', 1 => 'heart', 2 => 'base'];
    $notes = collect($notes ?? []);
    $lower = fn (string $text): string => app()->getLocale() === 'tr' ? tr_lower($text) : mb_strtolower($text);
    $tiers = [];

    if ($notes->isNotEmpty() && is_object($notes->first()) && isset($notes->first()->name)) {
        $grouped = $notes
            ->sortBy(fn ($note) => data_get($note, 'pivot.sort') ?? $note->sort ?? 0)
            ->groupBy(function ($note) use ($tierKeys) {
                $tier = data_get($note, 'pivot.tier') ?? $note->tier ?? 'top';

                return is_int($tier) ? ($tierKeys[$tier] ?? 'top') : (string) $tier;
            });

        foreach (array_keys($tierLabels) as $key) {
            if ($grouped->has($key)) {
                $tiers[] = [
                    'label' => $tierLabels[$key],
                    'items' => $grouped[$key]->values()->map(fn ($note) => [
                        'name' => $note->name,
                        // Only a note with its own page is a link (ScentNote::hasPage()).
                        'url' => method_exists($note, 'hasPage') ? ($note->hasPage() ? $note->url : null) : ($note->url ?? null),
                    ])->all(),
                ];
            }
        }
    } else {
        foreach ($notes as $key => $tier) {
            [$label, $values] = is_int($key) ? array_values((array) $tier) + [null, null] : [$key, $tier];
            $label = $tierLabels[$label] ?? $label;

            $tiers[] = is_iterable($values)
                ? ['label' => $label, 'items' => collect($values)->map(fn ($value) => is_array($value)
                    ? ['name' => $value['name'] ?? $value[0] ?? '', 'url' => $value['url'] ?? $value[1] ?? null]
                    : ['name' => (string) $value, 'url' => null])->all()]
                : ['label' => $label, 'text' => $values];
        }
    }
@endphp
<dl {{ $attributes->class(['scent-notes']) }}>@foreach ($tiers as $tier)<div class="scent-notes__tier"><dt class="scent-notes__label">{{ $tier['label'] }}</dt><dd class="scent-notes__values">@isset($tier['text']){{ $tier['text'] }}@else
@foreach ($tier['items'] as $item)@if (! $loop->first), @endif
@php($name = $loop->first ? $item['name'] : $lower($item['name']))
@if ($item['url'])<a href="{{ $item['url'] }}">{{ $name }}</a>@else{{ $name }}@endif
@endforeach
@endisset</dd></div>@endforeach
</dl>