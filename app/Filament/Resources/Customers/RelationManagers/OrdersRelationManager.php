<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Shared\Display;
use App\Models\Order;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** The customer's orders, newest first; a row opens the order page. */
class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Siparişler');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->orders()->count();

        return $count > 0 ? number_text($count) : null;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return CustomerResource::allows('view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('number')
            ->columns([
                TextColumn::make('number')
                    ->label(__('Sipariş No'))
                    ->fontFamily(FontFamily::Mono)
                    ->searchable(),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge(),
                TextColumn::make('payment_status')
                    ->label(__('Ödeme Durumu'))
                    ->badge(),
                TextColumn::make('grand_total')
                    ->label(__('Tutar'))
                    ->formatStateUsing(fn (?int $state): string => Display::money($state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('placed_at')
                    ->label(__('Tarih'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->sortable(),
            ])
            ->defaultSort('placed_at', 'desc')
            ->recordUrl(fn (Order $record): ?string => OrderResource::canView($record) ? OrderResource::getUrl('view', ['record' => $record]) : null)
            ->emptyStateHeading(__('Henüz sipariş yok'));
    }
}
