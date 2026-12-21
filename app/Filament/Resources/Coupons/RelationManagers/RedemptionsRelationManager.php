<?php

namespace App\Filament\Resources\Coupons\RelationManagers;

use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Shared\Display;
use App\Models\CouponRedemption;
use App\Models\Order;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The coupon's uses: which order, whose, how much it took off (read-only). */
class RedemptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'redemptions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Kullanımlar');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return CouponResource::canView($ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('Kullanım'))
            ->pluralModelLabel(__('Kullanımlar'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['order', 'user']))
            ->columns([
                TextColumn::make('order.number')
                    ->label(__('Sipariş'))
                    ->fontFamily(FontFamily::Mono)
                    ->url(fn (CouponRedemption $record): ?string => self::orderUrl($record->order))
                    ->searchable(),
                TextColumn::make('user.full_name')
                    ->label(__('Müşteri'))
                    ->state(fn (CouponRedemption $record): ?string => $record->user?->full_name ?? $record->order?->customer_name)
                    ->placeholder(__('Misafir')),
                TextColumn::make('amount')
                    ->label(__('İndirim'))
                    ->formatStateUsing(fn (int $state): string => Display::money($state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(__('Tarih'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->sortable(),
                TextColumn::make('reverted_at')
                    ->label(__('Durum'))
                    ->badge()
                    ->state(fn (CouponRedemption $record): string => $record->reverted_at !== null ? __('Geri Alındı') : __('Geçerli'))
                    ->color(fn (CouponRedemption $record): string => $record->reverted_at !== null ? 'gray' : 'success'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('reverted_at')
                    ->label(__('Durum'))
                    ->nullable()
                    ->placeholder(__('Tümü'))
                    ->trueLabel(__('Geri Alındı'))
                    ->falseLabel(__('Geçerli')),
            ])
            ->emptyStateHeading(__('Henüz kullanılmadı'));
    }

    /** The order's panel page when the order screen exists and the user may open it. */
    private static function orderUrl(?Order $order): ?string
    {
        if ($order === null || ! class_exists(OrderResource::class) || ! OrderResource::canView($order)) {
            return null;
        }

        return OrderResource::getUrl('view', ['record' => $order]);
    }
}
