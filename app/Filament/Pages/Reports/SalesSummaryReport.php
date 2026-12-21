<?php

namespace App\Filament\Pages\Reports;

use App\Domain\Reports\SalesReport;
use App\Enums\PaymentMethod;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** Satış Özeti: the period's sales against the period before (docs/40-blueprints/reports.md). */
class SalesSummaryReport extends ReportPage
{
    protected static ?string $slug = 'sales';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.reports.sales-summary';

    public static function getNavigationLabel(): string
    {
        return __('Satış Özeti');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Satış Özeti');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $report = app(SalesReport::class);
        $period = $this->period();
        $figures = $report->comparison($period);
        $timeline = $report->timeline($period);
        $methods = PaymentMethod::cases();

        return [
            'cards' => [
                $this->card(__('Ciro'), $figures['revenue']),
                $this->card(__('Sipariş'), $figures['orders'], money: false),
                $this->card(__('Ortalama Sepet'), $figures['average']),
                $this->card(__('Satılan Ürün'), $figures['units'], money: false),
                $this->card(__('Verilen İndirim'), $figures['discounts'], higherIsBetter: false),
                $this->card(__('İadeler'), $figures['refunds'], higherIsBetter: false),
                $this->card(__('Net Ciro'), $figures['net']),
                $this->card(__('Yeni Müşteri'), $figures['customers'], money: false),
            ],
            'series' => array_map(fn (PaymentMethod $method): string => $method->label(), $methods),
            'chartRows' => array_values(array_map(fn (array $row): array => [
                'label' => $row['label'],
                'values' => array_map(fn (PaymentMethod $method): int => intdiv($row['methods'][$method->value] ?? 0, 100), $methods),
            ], $timeline)),
            'timeline' => $timeline,
            'totals' => $figures,
        ];
    }
}
