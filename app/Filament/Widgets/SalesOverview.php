<?php

namespace App\Filament\Widgets;

use App\Domain\Reports\Period;
use App\Domain\Reports\SalesReport;
use App\Filament\Resources\Shared\Display;
use App\Filament\Widgets\Concerns\UsesDashboardPeriod;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The dashboard's sales cards (docs/40-blueprints/reports.md › Gösterge
 * paneli): the chosen period against the one before it, revenue and orders
 * with their small day-by-day line. No conversion rate: the shop has no
 * visit data to divide by.
 */
class SalesOverview extends StatsOverviewWidget
{
    use UsesDashboardPeriod;

    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected function getHeading(): ?string
    {
        return __('Satış');
    }

    protected function getDescription(): ?string
    {
        return __('Ödeme bekleyen ve iptal edilen siparişler sayılmaz; tutarlar KDV dâhil.');
    }

    protected function getStats(): array
    {
        $report = app(SalesReport::class);
        $period = $this->period();
        $figures = $report->comparison($period);
        $against = trans_choice('önceki :days günle', $period->days(), ['days' => number_text($period->days())]);
        $timeline = array_values($report->timeline($period));

        return [
            $this->stat(__('Ciro'), Display::money($figures['revenue']['current']), $figures['revenue']['change'], $against)
                ->chart(array_map(fn (array $row): int => intdiv($row['revenue'], 100), $timeline)),
            $this->stat(__('Sipariş'), number_text($figures['orders']['current']), $figures['orders']['change'], $against)
                ->chart(array_map(fn (array $row): int => $row['orders'], $timeline)),
            $this->stat(__('Ortalama Sepet'), Display::money($figures['average']['current']), $figures['average']['change'], $against),
            $this->stat(__('Yeni Müşteri'), number_text($figures['customers']['current']), $figures['customers']['change'], $against),
        ];
    }

    /** A card whose description says the change in words; the colour only supports it. */
    private function stat(string $label, string $value, ?float $change, string $against): Stat
    {
        $stat = Stat::make($label, $value);

        if ($change === null) {
            return $stat->description(__('Karşılaştırma yok (:against)', ['against' => $against]))->color('gray');
        }

        if ($change == 0.0) {
            return $stat->description(__('Değişim yok (:against)', ['against' => $against]))->color('gray');
        }

        return $stat
            ->description(__($change > 0 ? ':percent artış (:against)' : ':percent düşüş (:against)', [
                'percent' => percent(abs($change)),
                'against' => $against,
            ]))
            ->descriptionIcon($change > 0 ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown)
            ->color($change > 0 ? 'success' : 'danger');
    }
}
