<?php

namespace App\Filament\Resources\MarketplaceListings\Pages;

use App\Domain\Marketplace\MarketplaceSync;
use App\Filament\Resources\MarketplaceListings\MarketplaceListingResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListMarketplaceListings extends ListRecords
{
    protected static string $resource = MarketplaceListingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncAll')
                ->label(__('Hepsini Eşitle'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->requiresConfirmation()
                ->modalDescription(__('Stok ve fiyatı değişen ürünler pazaryerlerine şimdi gönderilir.'))
                ->visible(fn (): bool => MarketplaceListingResource::allows('sync'))
                ->authorize(fn (): bool => MarketplaceListingResource::allows('sync'))
                ->action(function (): void {
                    $result = app(MarketplaceSync::class)->run();

                    $notification = Notification::make()->title(__('Gönderilen: :pushed, reddedilen: :failed, değişmeyen: :skipped.', [
                        'pushed' => $result['pushed'],
                        'failed' => $result['failed'],
                        'skipped' => $result['skipped'],
                    ]));

                    $result['failed'] > 0 ? $notification->warning()->send() : $notification->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
