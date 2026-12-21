<?php

namespace App\Filament\Resources\ReturnRequests\Pages;

use App\Filament\Resources\ReturnRequests\Actions\ReturnRequestActions;
use App\Filament\Resources\ReturnRequests\ReturnRequestResource;
use App\Models\ReturnRequest;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ViewReturnRequest extends ViewRecord
{
    protected static string $resource = ReturnRequestResource::class;

    public function getTitle(): string|Htmlable
    {
        /** @var ReturnRequest $return */
        $return = $this->getRecord();

        return __('İade :number', ['number' => $return->number]);
    }

    protected function getHeaderActions(): array
    {
        return [
            ...ReturnRequestActions::primary(),
            Action::make('printReturnForm')
                ->label(__('İade Formu Yazdır'))
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (): string => route('print.return', $this->getRecord()), shouldOpenInNewTab: true),
            ActionGroup::make(ReturnRequestActions::secondary())
                ->label(__('Diğer İşlemler'))
                ->icon(Heroicon::OutlinedEllipsisVertical)
                ->button()
                ->color('gray'),
        ];
    }
}
