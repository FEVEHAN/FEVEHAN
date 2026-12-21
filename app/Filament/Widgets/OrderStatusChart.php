<?php

namespace App\Filament\Widgets;

use App\Domain\Reports\Period;
use App\Enums\OrderStatus;
use App\Filament\Widgets\Concerns\UsesDashboardPeriod;
use App\Models\Order;
use App\Providers\Filament\AdminPanelProvider;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;

/** How the orders placed in the period stand now: awaiting payment, preparing, shipped, delivered, cancelled, returned. */
class OrderStatusChart extends ChartWidget
{
    use UsesDashboardPeriod;

    protected static ?int $sort = 4;

    protected ?string $maxHeight = '260px';

    protected ?string $pollingInterval = null;

    public function getHeading(): string|Htmlable|null
    {
        return __('Sipariş Durumları');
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
        $period = $this->period();

        $counts = Order::query()
            ->whereBetween('placed_at', [$period->from, $period->until])
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $statuses = array_values(array_filter(OrderStatus::cases(), fn (OrderStatus $status): bool => ($counts[$status->value] ?? 0) > 0));

        return [
            'labels' => array_map(fn (OrderStatus $status): string => $status->label(), $statuses),
            'datasets' => [[
                'data' => array_map(fn (OrderStatus $status): int => (int) $counts[$status->value], $statuses),
                'backgroundColor' => array_map(fn (OrderStatus $status): string => $this->color($status), $statuses),
            ]],
        ];
    }

    private function color(OrderStatus $status): string
    {
        return match ($status->tone()) {
            'success' => AdminPanelProvider::FOREST[500],
            'danger' => 'oklch(0.577 0.245 27.325)',
            'warning' => 'oklch(0.769 0.188 70.08)',
            'info' => 'oklch(0.546 0.245 262.881)',
            default => AdminPanelProvider::STONE[400],
        };
    }
}
