<?php

namespace App\Filament\Resources\GiftCards\RelationManagers;

use App\Filament\Resources\GiftCards\GiftCardResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Shared\Display;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The card's statement: loads, spends and refunds in order, with the balance after each (read-only). */
class TransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'transactions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Hareketler');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return GiftCardResource::canView($ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('Hareket'))
            ->pluralModelLabel(__('Hareketler'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('order'))
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Tarih'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state)),
                TextColumn::make('amount')
                    ->label(__('Tutar'))
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '−').Display::money(abs($state)))
                    ->color(fn (int $state): string => $state >= 0 ? 'success' : 'danger')
                    ->alignEnd(),
                TextColumn::make('balance_after')
                    ->label(__('Sonraki Bakiye'))
                    ->formatStateUsing(fn (int $state): string => Display::money($state))
                    ->alignEnd(),
                TextColumn::make('order.number')
                    ->label(__('Sipariş'))
                    ->fontFamily(FontFamily::Mono)
                    ->url(fn (GiftCardTransaction $record): ?string => self::orderUrl($record->order))
                    ->placeholder(__('Yok')),
                TextColumn::make('note')
                    ->label(__('Açıklama'))
                    ->state(fn (GiftCardTransaction $record): ?string => $record->note)
                    ->placeholder(__('Yok'))
                    ->wrap(),
            ])
            ->emptyStateHeading(__('Henüz hareket yok'));
    }

    private static function orderUrl(?Order $order): ?string
    {
        if ($order === null || ! class_exists(OrderResource::class) || ! OrderResource::canView($order)) {
            return null;
        }

        return OrderResource::getUrl('view', ['record' => $order]);
    }
}
