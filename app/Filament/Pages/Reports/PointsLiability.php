<?php

namespace App\Filament\Pages\Reports;

use App\Domain\Reports\PointsLiabilityReport;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Puan Yükümlülüğü: the points customers can still spend, what they are
 * worth, when they lapse; the period only drives the movements table.
 */
class PointsLiability extends ReportPage
{
    protected static ?string $slug = 'points';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.reports.points-liability';

    public static function getNavigationLabel(): string
    {
        return __('Puan Yükümlülüğü');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Puan Yükümlülüğü');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('Bugünkü bakiyeler; seçilen dönem yalnız hareket tablosunu değiştirir.');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $report = app(PointsLiabilityReport::class);
        $expiries = $report->expiries();

        return [
            'totals' => $report->totals(),
            'expiries' => $expiries,
            'tiers' => $report->tiers(),
            'flow' => $report->flow($this->period()),
            'chartRows' => array_values(array_map(fn (array $row): array => [
                'label' => $row['label'],
                'values' => [$row['points']],
            ], $expiries)),
        ];
    }
}
