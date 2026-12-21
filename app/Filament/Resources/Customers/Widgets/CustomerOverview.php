<?php

namespace App\Filament\Resources\Customers\Widgets;

use App\Domain\Reports\SalesReport;
use App\Filament\Resources\Shared\Display;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;

/**
 * At the top of a customer's page: how many orders, how much they spent
 * (without waiting-for-payment and cancelled orders, as in the reports),
 * the last order and the points they can use.
 */
class CustomerOverview extends StatsOverviewWidget
{
    public ?Model $record = null;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        if (! $this->record instanceof User) {
            return [];
        }

        $counted = $this->record->orders()
            ->whereNotIn('status', array_map(fn ($status): string => $status->value, SalesReport::UNCOUNTED));
        $orders = (clone $counted)->count();
        $spent = (int) (clone $counted)->sum('grand_total');
        $last = (clone $counted)->max('placed_at');
        $points = (int) ($this->record->loyaltyAccount?->balance_available ?? 0);

        return [
            Stat::make(__('Sipariş'), number_text($orders)),
            Stat::make(__('Toplam Harcama'), Display::money($spent))
                ->description($orders > 0 ? __('Sipariş başına :amount', ['amount' => Display::money(intdiv($spent, $orders))]) : null),
            Stat::make(__('Son Sipariş'), $last !== null ? Display::dateTime($last) : __('Yok')),
            Stat::make(__('Kullanılabilir Puan'), number_text($points)),
        ];
    }
}
