<?php

namespace App\Filament\Resources\Subscriptions\RelationManagers;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Shared\Display;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Models\Order;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Each delivery of the subscription is its own order (read-only). */
class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Siparişler');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return SubscriptionResource::canView($ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('Sipariş'))
            ->pluralModelLabel(__('Siparişler'))
            ->columns([
                TextColumn::make('number')
                    ->label(__('Numara'))
                    ->fontFamily(FontFamily::Mono)
                    ->url(fn (Order $record): ?string => self::orderUrl($record)),
                TextColumn::make('placed_at')
                    ->label(__('Tarih'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok')),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge(),
                TextColumn::make('grand_total')
                    ->label(__('Tutar'))
                    ->formatStateUsing(fn (int $state): string => Display::money($state))
                    ->alignEnd(),
            ])
            ->emptyStateHeading(__('Henüz teslimat yok'));
    }

    private static function orderUrl(Order $order): ?string
    {
        if (! class_exists(OrderResource::class) || ! OrderResource::canView($order)) {
            return null;
        }

        return OrderResource::getUrl('view', ['record' => $order]);
    }
}
