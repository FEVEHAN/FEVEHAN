{{--
    The report's headline figures: the value, the previous period's value
    and the change in words; the badge colour only supports the text.
    Included with cards: [['label', 'value', 'previous', 'change' (float|null), 'good' (bool|null)]].
--}}
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ($cards as $card)
        <x-filament::section compact>
            <dl class="grid gap-1">
                <dt class="text-sm text-gray-500 dark:text-gray-400">{{ $card['label'] }}</dt>
                <dd class="text-2xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ $card['value'] }}</dd>
                <dd class="flex flex-wrap items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                    @if ($card['change'] === null)
                        <x-filament::badge color="gray">{{ __('Karşılaştırma yok') }}</x-filament::badge>
                    @else
                        <x-filament::badge :color="$card['good'] === null ? 'gray' : ($card['good'] ? 'success' : 'danger')">
                            {{ $card['change'] > 0 ? __(':percent artış', ['percent' => percent(abs($card['change']))]) : ($card['change'] < 0 ? __(':percent düşüş', ['percent' => percent(abs($card['change']))]) : __('Değişim yok')) }}
                        </x-filament::badge>
                    @endif
                    <span>{{ __('Önceki: :value', ['value' => $card['previous']]) }}</span>
                </dd>
            </dl>
        </x-filament::section>
    @endforeach
</div>
