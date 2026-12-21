<?php

namespace App\Filament\Resources\StockAlerts\Tables;

use App\Filament\Resources\Shared\Display;
use App\Models\Product;
use App\Models\StockAlert;
use App\Support\Localization\Locales;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockAlertsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'variant', 'user', 'alternative']))
            ->columns([
                TextColumn::make('product.name')
                    ->label(__('Ürün'))
                    ->state(fn (StockAlert $record): ?string => $record->product?->name)
                    ->description(fn (StockAlert $record): string => $record->variant !== null ? $record->variant->label : __('Tüm boyutlar'))
                    ->placeholder(__('Ürün kaldırıldı')),
                TextColumn::make('email')
                    ->label(__('E-posta'))
                    ->description(fn (StockAlert $record): ?string => $record->user?->full_name)
                    ->searchable()
                    ->copyable(),
                TextColumn::make('locale')
                    ->label(__('Dil'))
                    ->formatStateUsing(fn (string $state): string => mb_strtoupper($state)),
                TextColumn::make('alternative.name')
                    ->label(__('Önerilen Koku'))
                    ->state(fn (StockAlert $record): ?string => $record->alternative?->name)
                    ->placeholder(__('Yok'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label(__('İstek Tarihi'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->sortable(),
                TextColumn::make('notified_at')
                    ->label(__('Durum'))
                    ->badge()
                    ->state(fn (StockAlert $record): string => $record->notified_at !== null ? __('Bildirildi') : __('Bekliyor'))
                    ->color(fn (StockAlert $record): string => $record->notified_at !== null ? 'success' : 'warning')
                    ->description(fn (StockAlert $record): ?string => Display::dateTime($record->notified_at)),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options([
                        'waiting' => __('Bekliyor'),
                        'notified' => __('Bildirildi'),
                    ])
                    ->default('waiting')
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'waiting' => $query->waiting(),
                        'notified' => $query->whereNotNull('notified_at'),
                        default => $query,
                    }),
                SelectFilter::make('product_id')
                    ->label(__('Ürün'))
                    ->searchable()
                    ->options(fn (): array => self::requestedProducts()->limit(200)->get(['id', 'name'])
                        ->mapWithKeys(fn (Product $product): array => [$product->getKey() => (string) $product->name])
                        ->sort()
                        ->all())
                    ->getSearchResultsUsing(fn (string $search): array => self::requestedProducts()
                        ->where(fn (Builder $query): Builder => $query->where('name->tr', 'like', '%'.$search.'%')->orWhere('name->en', 'like', '%'.$search.'%'))
                        ->limit(50)
                        ->get(['id', 'name'])
                        ->mapWithKeys(fn (Product $product): array => [$product->getKey() => (string) $product->name])
                        ->all())
                    ->getOptionLabelUsing(fn (mixed $value): ?string => (string) Product::query()->find($value, ['id', 'name'])?->name),
                SelectFilter::make('locale')
                    ->label(__('Dil'))
                    ->options(fn (): array => Locales::options()),
            ])
            ->recordActions([
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * The products somebody is waiting for: the filter lists the first 200
     * and finds the rest by search, so a large shop does not load them all.
     *
     * @return Builder<Product>
     */
    private static function requestedProducts(): Builder
    {
        return Product::query()->whereIn('id', StockAlert::query()->select('product_id'));
    }
}
