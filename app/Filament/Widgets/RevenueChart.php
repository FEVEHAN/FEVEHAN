<?php

namespace App\Filament\Widgets;

use App\Domain\Reports\SalesReport;
use App\Filament\Widgets\Concerns\UsesDashboardPeriod;
use App\Providers\Filament\AdminPanelProvider;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;

/** Revenue (TL) and the number of orders, day by day, week by week or month by month as the period is long. */
class RevenueChart extends ChartWidget
{
    use UsesDashboardPeriod;

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    protected ?string $pollingInterval = null;

    public function getHeading(): string|Htmlable|null
    {
        return __('Ciro ve Sipariş');
    }

    public function getDescription(): string|Htmlable|null
    {
        return $this->period()->label().'.';
    }

    protected function getType(): string
    {
        return 'line';
    }

    /** @return array<string, mixed> */
    protected function getData(): array
    {
        $rows = array_values(app(SalesReport::class)->timeline($this->period()));

        return [
            'labels' => array_column($rows, 'label'),
            'datasets' => [
                [
                    'label' => __('Ciro (TL)'),
                    'data' => array_map(fn (array $row): int => intdiv($row['revenue'], 100), $rows),
                    'borderColor' => AdminPanelProvider::FOREST[500],
                    'backgroundColor' => 'transparent',
                    'tension' => 0.3,
                    'yAxisID' => 'revenue',
                ],
                [
                    'label' => __('Sipariş'),
                    'data' => array_column($rows, 'orders'),
                    'borderColor' => AdminPanelProvider::STONE[400],
                    'backgroundColor' => 'transparent',
                    'borderDash' => [5, 4],
                    'tension' => 0.3,
                    'yAxisID' => 'orders',
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    protected function getOptions(): array
    {
        return [
            'scales' => [
                'revenue' => ['position' => 'left', 'beginAtZero' => true, 'title' => ['display' => true, 'text' => __('Ciro (TL)')]],
                'orders' => ['position' => 'right', 'beginAtZero' => true, 'grid' => ['drawOnChartArea' => false], 'ticks' => ['precision' => 0], 'title' => ['display' => true, 'text' => __('Sipariş')]],
            ],
        ];
    }
}
