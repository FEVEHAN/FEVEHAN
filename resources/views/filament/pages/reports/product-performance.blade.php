<x-filament-panels::page>
    @vite('resources/css/filament/admin/reports.css')

    {{ $this->form }}

    @include('filament.pages.reports.partials.cards', ['cards' => $cards])

    @if ($rows->isEmpty())
        <x-filament::section>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Bu dönemde satılan ürün yok.') }}</p>
        </x-filament::section>
    @else
        <x-filament::section :heading="__('En Çok Ciro Getiren 10 Ürün')">
            <x-chart.bar
                :title="__('Ciro (TL)')"
                :series="[__('Ciro')]"
                :rows="$chartRows"
                unit=" TL"
                id="product-revenue"
            />
        </x-filament::section>

        <x-filament::section :heading="__('Ürünler')" :description="__('Ciroya göre ilk 50 ürün; iade oranı satılan adede göre.')">
            <div class="overflow-x-auto">
                <table class="w-full text-start text-sm">
                    <caption class="sr-only">{{ __('Ürünler') }}</caption>
                    <thead>
                        <tr class="border-b border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400">
                            <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('Ürün') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Adet') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Sipariş') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Ciro') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Ciro Payı') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('İade Edilen') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('İade Oranı') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($rows as $row)
                            <tr>
                                <th scope="row" class="px-3 py-2 text-start font-normal">{{ $row['name'] }}</th>
                                <td class="px-3 py-2 text-end tabular-nums">{{ number_text($row['units']) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ number_text($row['orders']) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ money($row['revenue']) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ percent($row['share']) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ number_text($row['returned']) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ percent($row['return_rate']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
