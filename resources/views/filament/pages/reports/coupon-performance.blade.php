<x-filament-panels::page>
    @vite('resources/css/filament/admin/reports.css')

    {{ $this->form }}

    @include('filament.pages.reports.partials.cards', ['cards' => $cards])

    @if ($rows->isEmpty())
        <x-filament::section>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Bu dönemde kupon kullanılmadı.') }}</p>
        </x-filament::section>
    @else
        <x-filament::section :heading="__('En Çok İndirim Veren 10 Kod')">
            <x-chart.bar
                :title="__('Verilen indirim (TL)')"
                :series="[__('İndirim')]"
                :rows="$chartRows"
                unit=" TL"
                id="coupon-discount"
            />
        </x-filament::section>

        <x-filament::section :heading="__('Kodlar')" :description="__('İptal edilen siparişlerdeki kullanımlar sayılmaz; indirim oranı verilen indirimin kuponlu ciroya oranıdır.')">
            <div class="overflow-x-auto">
                <table class="w-full text-start text-sm">
                    <caption class="sr-only">{{ __('Kodlar') }}</caption>
                    <thead>
                        <tr class="border-b border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400">
                            <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('Kod') }}</th>
                            <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('İndirim') }}</th>
                            <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('Kaynak') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Kullanım') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Müşteri') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Verilen İndirim') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Kuponlu Ciro') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Ortalama Sepet') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('İndirim Oranı') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($rows as $row)
                            <tr>
                                <th scope="row" class="px-3 py-2 text-start font-mono font-normal">{{ $row['code'] }}</th>
                                <td class="px-3 py-2">{{ $row['type'] }}</td>
                                <td class="px-3 py-2">{{ $row['source'] }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ number_text($row['uses']) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ number_text($row['customers']) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ money($row['discount']) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ money($row['revenue']) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ money($row['average']) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ percent($row['cost_ratio']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
