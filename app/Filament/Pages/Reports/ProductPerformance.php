<?php

namespace App\Filament\Pages\Reports;

use App\Domain\Reports\ProductPerformanceReport;
use App\Domain\Reports\SalesReport;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** Ürün Performansı: the best-selling products of the period and how often they come back. */
class ProductPerformance extends ReportPage
{
    protected static ?string $slug = 'products';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.reports.product-performance';

    public static function getNavigationLabel(): string
    {
        return __('Ürün Performansı');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Ürün Performansı');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $period = $this->period();
        $rows = app(ProductPerformanceReport::class)->rows($period);
        $figures = app(SalesReport::class)->comparison($period);

        return [
            'rows' => $rows,
            'cards' => [
                $this->card(__('Satılan Ürün'), $figures['units'], money: false),
                $this->card(__('Ciro'), $figures['revenue']),
                $this->card(__('Sipariş'), $figures['orders'], money: false),
                $this->card(__('İadeler'), $figures['refunds'], higherIsBetter: false),
            ],
            'chartRows' => $rows->take(10)->map(fn (array $row): array => [
                'label' => $row['name'],
                'values' => [intdiv($row['revenue'], 100)],
            ])->all(),
        ];
    }
}
