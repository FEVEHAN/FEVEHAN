<?php

namespace App\Filament\Resources\MarketplaceListings\Tables;

use App\Domain\Marketplace\MarketplaceSync;
use App\Filament\Resources\MarketplaceListings\MarketplaceListingResource;
use App\Filament\Resources\Shared\Display;
use App\Models\MarketplaceListing;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MarketplaceListingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('variant.product'))
            ->columns([
                TextColumn::make('channel')
                    ->label(__('Pazaryeri'))
                    ->formatStateUsing(fn (MarketplaceListing $record): string => $record->channelName())
                    ->description(fn (MarketplaceListing $record): string => MarketplaceListingResource::connection($record->channel)[0])
                    ->sortable(),
                TextColumn::make('variant.product.name')
                    ->label(__('Ürün'))
                    ->description(fn (MarketplaceListing $record): ?string => $record->variant?->name)
                    ->wrap(),
                TextColumn::make('external_sku')
                    ->label(__('Barkod'))
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->searchable(),
                TextColumn::make('synced_stock')
                    ->label(__('Bildirilen Stok'))
                    ->placeholder(__('Yok'))
                    ->alignEnd(),
                TextColumn::make('synced_price')
                    ->label(__('Bildirilen Fiyat'))
                    ->formatStateUsing(fn (mixed $state): ?string => $state === null ? null : Display::money((int) $state))
                    ->placeholder(__('Yok'))
                    ->alignEnd(),
                TextColumn::make('last_status')
                    ->label(__('Son Durum'))
                    ->badge()
                    ->state(fn (MarketplaceListing $record): string => match (true) {
                        ! $record->is_active => __('Kapalı'),
                        $record->last_status === 'ok' => __('Eşitlendi'),
                        $record->last_status === 'failed' => __('Reddedildi'),
                        default => __('Bekliyor'),
                    })
                    ->color(fn (MarketplaceListing $record): string => match (true) {
                        ! $record->is_active => 'gray',
                        $record->last_status === 'ok' => 'success',
                        $record->last_status === 'failed' => 'danger',
                        default => 'warning',
                    })
                    ->tooltip(fn (MarketplaceListing $record): ?string => $record->last_error),
                TextColumn::make('last_synced_at')
                    ->label(__('Son Eşitleme'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok'))
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('channel')
                    ->label(__('Pazaryeri'))
                    ->options((array) config('marketplace.channels')),
                SelectFilter::make('last_status')
                    ->label(__('Son Durum'))
                    ->options(['ok' => __('Eşitlendi'), 'failed' => __('Reddedildi')]),
            ])
            ->recordActions([
                Action::make('sync')
                    ->label(__('Şimdi Eşitle'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (): bool => MarketplaceListingResource::allows('sync'))
                    ->authorize(fn (): bool => MarketplaceListingResource::allows('sync'))
                    ->action(function (MarketplaceListing $record): void {
                        $result = app(MarketplaceSync::class)->sync($record, force: true);

                        $notification = Notification::make();
                        $result === 'pushed'
                            ? $notification->success()->title(__('Pazaryerine gönderildi.'))->send()
                            : $notification->danger()->title(__('Gönderilemedi.'))->body($record->fresh()->last_error)->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
