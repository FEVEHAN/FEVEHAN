<x-filament-panels::page>
    @vite('resources/css/filament/admin/reports.css')

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-filament::section compact>
            <dl class="grid gap-1">
                <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('Kullanılabilir Puan') }}</dt>
                <dd class="text-2xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ number_text($totals['available']) }}</dd>
                <dd class="text-sm text-gray-500 dark:text-gray-400">{{ __('Karşılığı: :value', ['value' => money($totals['available_value'])]) }}</dd>
            </dl>
        </x-filament::section>
        <x-filament::section compact>
            <dl class="grid gap-1">
                <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('Bekleyen Puan') }}</dt>
                <dd class="text-2xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ number_text($totals['pending']) }}</dd>
                <dd class="text-sm text-gray-500 dark:text-gray-400">{{ __('Karşılığı: :value', ['value' => money($totals['pending_value'])]) }}</dd>
            </dl>
        </x-filament::section>
        <x-filament::section compact>
            <dl class="grid gap-1">
                <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('Toplam Yükümlülük') }}</dt>
                <dd class="text-2xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ money($totals['available_value'] + $totals['pending_value']) }}</dd>
                <dd class="text-sm text-gray-500 dark:text-gray-400">{{ __('1 puan = :value', ['value' => money((int) config('loyalty.point_value'))]) }}</dd>
            </dl>
        </x-filament::section>
        <x-filament::section compact>
            <dl class="grid gap-1">
                <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('Bakiyeli Hesap') }}</dt>
                <dd class="text-2xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ number_text($totals['holders']) }}</dd>
                <dd class="text-sm text-gray-500 dark:text-gray-400">{{ trans_choice(':count hesaptan', $totals['accounts'], ['count' => number_text($totals['accounts'])]) }}</dd>
            </dl>
        </x-filament::section>
    </div>

    <x-filament::section :heading="__('Sona Erme Takvimi')" :description="__('Kullanılabilir puanların ne zaman sona ereceği; bugünden itibaren.')">
        <x-chart.bar
            :title="__('Puan')"
            :series="[__('Puan')]"
            :rows="$chartRows"
            id="points-expiry"
        />
        <div class="mt-4 overflow-x-auto">
            <table class="w-full text-start text-sm">
                <caption class="sr-only">{{ __('Sona Erme Takvimi') }}</caption>
                <thead>
                    <tr class="border-b border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400">
                        <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('Sona Erme') }}</th>
                        <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Puan') }}</th>
                        <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Karşılığı') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @foreach ($expiries as $row)
                        <tr>
                            <th scope="row" class="px-3 py-2 text-start font-normal">{{ $row['label'] }}</th>
                            <td class="px-3 py-2 text-end tabular-nums">{{ number_text($row['points']) }}</td>
                            <td class="px-3 py-2 text-end tabular-nums">{{ money($row['value']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <div class="grid gap-6 xl:grid-cols-2">
        <x-filament::section :heading="__('Seviyeye Göre')">
            <div class="overflow-x-auto">
                <table class="w-full text-start text-sm">
                    <caption class="sr-only">{{ __('Seviyeye Göre') }}</caption>
                    <thead>
                        <tr class="border-b border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400">
                            <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('Seviye') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Hesap') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Puan') }}</th>
                            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Karşılığı') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($tiers as $row)
                            <tr>
                                <th scope="row" class="px-3 py-2 text-start font-normal">{{ $row['label'] }}</th>
                                <td class="px-3 py-2 text-end tabular-nums">{{ number_text($row['accounts']) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ number_text($row['points']) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ money($row['value']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('Dönemdeki Hareket')" :description="$this->period()->label()">
            <div class="mb-4">{{ $this->form }}</div>
            @if ($flow === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Bu dönemde puan hareketi yok.') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-start text-sm">
                        <caption class="sr-only">{{ __('Dönemdeki Hareket') }}</caption>
                        <thead>
                            <tr class="border-b border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400">
                                <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('Tür') }}</th>
                                <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Yazılan') }}</th>
                                <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Düşülen') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @foreach ($flow as $row)
                                <tr>
                                    <th scope="row" class="px-3 py-2 text-start font-normal">{{ $row['label'] }}</th>
                                    <td class="px-3 py-2 text-end tabular-nums">{{ $row['credit'] > 0 ? number_text($row['credit']) : __('Yok') }}</td>
                                    <td class="px-3 py-2 text-end tabular-nums">{{ $row['debit'] > 0 ? number_text($row['debit']) : __('Yok') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
