<?php

namespace App\Filament\Widgets;

use App\Domain\Reports\SalesReport;
use App\Enums\PaymentMethod;
use App\Filament\Widgets\Concerns\UsesDashboardPeriod;
use App\Providers\Filament\AdminPanelProvider;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;

/** The period's revenue by how it was paid: card, bank transfer, cash on delivery. */
class PaymentMethodChart extends ChartWidget
{
    use UsesDashboardPeriod;

    protected static ?int $sort = 5;

    protected ?string $maxHeight = '260px';

    protected ?string $pollingInterval = null;

    public function getHeading(): string|Htmlable|null
    {
        return __('Ödeme Yöntemine Göre Ciro');
    }

    public function getDescription(): string|Htmlable|null
    {
        return $this->period()->label().'.';
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    /** @return array<string, mixed> */
    protected function getData(): array
    {
        $totals = SalesReport::countedOrders($this->period())
            ->toBase()
            ->selectRaw('payment_method, coalesce(sum(grand_total), 0) as revenue')
            ->groupBy('payment_method')
            ->pluck('revenue', 'payment_method');

        $methods = array_values(array_filter(PaymentMethod::cases(), fn (PaymentMethod $method): bool => ($totals[$method->value] ?? 0) > 0));
        $colors = [AdminPanelProvider::FOREST[500], AdminPanelProvider::STONE[400], 'oklch(0.769 0.188 70.08)'];

        return [
            'labels' => array_map(fn (PaymentMethod $method): string => $method->label(), $methods),
            'datasets' => [[
                'data' => array_map(fn (PaymentMethod $method): int => intdiv((int) $totals[$method->value], 100), $methods),
                'backgroundColor' => array_slice($colors, 0, count($methods)),
            ]],
        ];
    }
}
