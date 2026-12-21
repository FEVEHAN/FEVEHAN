<?php

namespace App\Filament\Pages\Reports;

use App\Domain\Reports\CouponPerformanceReport;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** Kupon Performansı: what each code gave away and what its orders brought. */
class CouponPerformance extends ReportPage
{
    protected static ?string $slug = 'coupons';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.reports.coupon-performance';

    public static function getNavigationLabel(): string
    {
        return __('Kupon Performansı');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Kupon Performansı');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $report = app(CouponPerformanceReport::class);
        $period = $this->period();
        $rows = $report->rows($period);
        $before = $report->rows($period->previous());

        $compare = fn (string $key): array => [
            'current' => (int) $rows->sum($key),
            'previous' => (int) $before->sum($key),
            'change' => (int) $before->sum($key) !== 0
                ? round(((int) $rows->sum($key) - (int) $before->sum($key)) * 100 / (int) $before->sum($key), 1)
                : null,
        ];

        return [
            'rows' => $rows,
            'cards' => [
                $this->card(__('Kuponlu Sipariş'), $compare('uses'), money: false),
                $this->card(__('Verilen İndirim'), $compare('discount'), higherIsBetter: false),
                $this->card(__('Kuponlu Ciro'), $compare('revenue')),
                $this->card(__('Kullanılan Kod'), [
                    'current' => $rows->count(),
                    'previous' => $before->count(),
                    'change' => $before->count() > 0 ? round(($rows->count() - $before->count()) * 100 / $before->count(), 1) : null,
                ], money: false),
            ],
            'chartRows' => $rows->take(10)->map(fn (array $row): array => [
                'label' => $row['code'],
                'values' => [intdiv($row['discount'], 100)],
            ])->all(),
        ];
    }
}
