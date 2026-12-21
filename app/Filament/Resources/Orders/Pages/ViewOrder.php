<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\Actions\OrderActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The order page: the next steps as buttons, the rarer ones (payment link,
 * invoice, update, refund, cancel) under "Diğer İşlemler".
 */
class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string|Htmlable
    {
        /** @var Order $order */
        $order = $this->getRecord();

        return __('Sipariş :number', ['number' => $order->number]);
    }

    protected function getHeaderActions(): array
    {
        return [
            ...OrderActions::primary(),
            ActionGroup::make(OrderActions::secondary())
                ->label(__('Diğer İşlemler'))
                ->icon(Heroicon::OutlinedEllipsisVertical)
                ->button()
                ->color('gray'),
        ];
    }
}
