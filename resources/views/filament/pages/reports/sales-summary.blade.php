<x-filament-panels::page>
    @vite('resources/css/filament/admin/reports.css')

    {{ $this->form }}

    @include('filament.pages.reports.partials.cards', ['cards' => $cards])

    <x-filament::section :heading="__('Ödeme Yöntemine Göre Ciro')">
        @if ($totals['orders']['current'] > 0)
            <x-chart.bar
                :title="__('Ciro (TL)')"
                :series="$series"
                :rows="$chartRows"
                unit=" TL"
                id="sales-by-method"
            />
        @else
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Bu dönemde sayılan sipariş yok.') }}</p>
        @endif
    </x-filament::section>

    <x-filament::section :heading="__('Dönem Dökümü')">
        <div class="overflow-x-auto">
            <table class="w-full text-start text-sm">
                <caption class="sr-only">{{ __('Dönem Dökümü') }}</caption>
                <thead>
                    <tr class="border-b border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400">
                        <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('Dönem') }}</th>
                        <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Sipariş') }}</th>
                        <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Ciro') }}</th>
                        <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Ortalama Sepet') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @foreach ($timeline as $row)
                        <tr>
                            <th scope="row" class="px-3 py-2 text-start font-normal">{{ $row['label'] }}</th>
                            <td class="px-3 py-2 text-end tabular-nums">{{ number_text($row['orders']) }}</td>
                            <td class="px-3 py-2 text-end tabular-nums">{{ money($row['revenue']) }}</td>
                            <td class="px-3 py-2 text-end tabular-nums">{{ $row['orders'] > 0 ? money(intdiv($row['revenue'], $row['orders'])) : __('Yok') }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="border-t border-gray-200 font-semibold dark:border-white/10">
                        <th scope="row" class="px-3 py-2 text-start">{{ __('Toplam') }}</th>
                        <td class="px-3 py-2 text-end tabular-nums">{{ number_text($totals['orders']['current']) }}</td>
                        <td class="px-3 py-2 text-end tabular-nums">{{ money($totals['revenue']['current']) }}</td>
                        <td class="px-3 py-2 text-end tabular-nums">{{ money($totals['average']['current']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
