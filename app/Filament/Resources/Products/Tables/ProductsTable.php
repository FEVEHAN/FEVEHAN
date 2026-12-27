<?php

namespace App\Filament\Resources\Products\Tables;

use App\Domain\Media\ImageVariants;
use App\Enums\Availability;
use App\Enums\ProductBadge;
use App\Enums\ProductStatus;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Schemas\ProductFormData;
use App\Filament\Resources\Shared\MissingTranslationFilter;
use App\Filament\Support\BulkUndo;
use App\Filament\Support\Options;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use App\Models\Product;
use App\Models\ProductTypeOption;
use App\Models\ProductVariant;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['variants', 'images', 'category']))
            ->defaultSort('updated_at', 'desc')
            ->groups([
                Group::make('status')->label(__('Durum'))->getTitleFromRecordUsing(fn (Product $record): string => $record->status->label()),
                Group::make('category_id')->label(__('Kategori'))->getTitleFromRecordUsing(fn (Product $record): string => (string) ($record->category?->translate('name', 'tr') ?? __('Kategorisiz'))),
            ])
            ->recordClasses(fn (Product $record): ?string => self::stockColor($record) === 'danger' ? 'bg-danger-50 dark:bg-danger-400/10' : null)
            ->columns([
                ImageColumn::make('cover')
                    ->label(__('Görsel'))
                    ->state(fn (Product $record): ?string => ImageVariants::previewUrl($record->images->first()?->path, 80))
                    ->imageHeight(48)
                    ->imageWidth(40)
                    ->extraImgAttributes(['class' => 'object-cover', 'loading' => 'lazy']),
                TextColumn::make('name')
                    ->label(__('Ürün'))
                    ->state(fn (Product $record): string => (string) $record->translate('name', 'tr'))
                    ->description(fn (Product $record): string => $record->kind_label)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query): Builder => $query
                        ->where('search_text', 'like', '%'.ProductResource::searchTerm($search).'%')
                        ->orWhereHas('variants', fn (Builder $query): Builder => $query->where('sku', 'like', '%'.mb_strtoupper(trim($search)).'%'))))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('name->tr', $direction))
                    ->wrap(),
                TextColumn::make('type')
                    ->label(__('Tür'))
                    ->formatStateUsing(fn (Product $record): string => ProductTypeOption::nameOf($record->getAttributes()['product_type_id'] ?? null, 'tr') ?? $record->type->label())
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
                TextColumn::make('category')
                    ->label(__('Kategori'))
                    ->state(fn (Product $record): ?string => $record->category?->translate('name', 'tr'))
                    ->toggleable(),
                TextColumn::make('price')
                    ->label(__('Fiyat'))
                    ->state(fn (Product $record): ?string => $record->price !== null ? money($record->price) : null)
                    ->description(fn (Product $record): ?string => $record->compare_at_price !== null && $record->compare_at_price > (int) $record->price
                        ? __('Önceki fiyat :amount', ['amount' => money($record->compare_at_price)])
                        : null)
                    ->alignEnd(),
                TextColumn::make('stock')
                    ->label(__('Stok'))
                    ->state(fn (Product $record): ?int => self::stockTotal($record))
                    ->placeholder(__('Sayılmıyor'))
                    ->numeric()
                    ->badge()
                    ->color(fn (Product $record): string => self::stockColor($record))
                    ->description(fn (Product $record): string => trans_choice(':count boy', $record->variants->count(), ['count' => $record->variants->count()]))
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge()
                    ->color(fn (ProductStatus $state): string => match ($state) {
                        ProductStatus::Active => 'success',
                        ProductStatus::Draft => 'warning',
                        ProductStatus::Archived => 'gray',
                    }),
                TextColumn::make('availability')
                    ->label(__('Satış Durumu'))
                    ->badge()
                    ->color(fn (Availability $state): string => $state === Availability::Discontinued ? 'gray' : (string) $state->getColor())
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('published_at')
                    ->label(__('Yayın Zamanı'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label(__('Güncellenme'))
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Trash::filter(),
                ...MissingTranslationFilter::all(),
                SelectFilter::make('type')->attribute('product_type_id')
                    ->label(__('Tür'))
                    ->options(fn (): array => ProductTypeOption::options())
                    ->multiple(),
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options(ProductStatus::class),
                SelectFilter::make('availability')
                    ->label(__('Satış Durumu'))
                    ->options(Availability::class),
                SelectFilter::make('category_id')
                    ->label(__('Kategori'))
                    ->options(fn (): array => Options::categories())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->where(fn (Builder $query): Builder => $query
                            ->where('category_id', $data['value'])
                            ->orWhereIn('category_id', fn ($sub) => $sub->select('id')->from('categories')->where('parent_id', $data['value'])))
                        : $query),
                SelectFilter::make('badge')
                    ->label(__('Rozet'))
                    ->options(ProductBadge::class),
                SelectFilter::make('stock_state')
                    ->label(__('Stok Durumu'))
                    ->options([
                        'out' => __('Tükenen Boyu Olan'),
                        'low' => __('Eşik Altında Boyu Olan'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'out' => $query->whereHas('variants', fn (Builder $query): Builder => $query->whereNotNull('stock')->where('stock', '<=', 0)),
                        'low' => $query->whereHas('variants', fn (Builder $query): Builder => $query
                            ->whereNotNull('stock')
                            ->where('stock', '>', 0)
                            ->whereRaw('stock <= coalesce(low_stock_threshold, ?)', [(int) config('shop.low_stock_threshold')])),
                        default => $query,
                    }),
            ])
            ->recordActions([
                Trash::restore(),
                Trash::forceDelete(),
                ViewAction::make(),
                EditAction::make(),
                StorefrontAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publish')
                        ->label(__('Yayınla'))
                        ->icon(Heroicon::OutlinedEye)
                        ->requiresConfirmation()
                        ->modalDescription(__('Seçilen ürünler yayına alınır; yayın zamanı olmayanlar şimdi yayınlanır.'))
                        ->authorize(fn (): bool => ProductResource::allows('update'))
                        ->action(BulkUndo::wrap(['status', 'published_at'], ':count ürün yayına alındı.', fn (Collection $records): int => $records->each(fn (Product $product) => $product->update([
                            'status' => ProductStatus::Active,
                            'published_at' => $product->published_at ?? now(),
                        ]))->count()))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('draft')
                        ->label(__('Taslağa Al'))
                        ->icon(Heroicon::OutlinedPencilSquare)
                        ->requiresConfirmation()
                        ->authorize(fn (): bool => ProductResource::allows('update'))
                        ->action(BulkUndo::wrap(['status'], ':count ürün taslağa alındı.', fn (Collection $records): int => $records->each(fn (Product $product) => $product->update(['status' => ProductStatus::Draft]))->count()))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('archive')
                        ->label(__('Arşivle'))
                        ->icon(Heroicon::OutlinedArchiveBox)
                        ->requiresConfirmation()
                        ->modalDescription(__('Arşivlenen ürün mağazada görünmez; siparişlerdeki kaydı kalır.'))
                        ->authorize(fn (): bool => ProductResource::allows('update'))
                        ->action(BulkUndo::wrap(['status'], ':count ürün arşivlendi.', fn (Collection $records): int => $records->each(fn (Product $product) => $product->update(['status' => ProductStatus::Archived]))->count()))
                        ->deselectRecordsAfterCompletion(),
                    ...Trash::bulkActions(),
                    DeleteBulkAction::make()
                        ->action(function (DeleteBulkAction $action, Collection $records): void {
                            $records->each(function (Product $product) use ($action): void {
                                $blocker = ProductFormData::deletionBlocker($product);

                                if ($blocker !== null) {
                                    $action->reportBulkProcessingFailure('subscribed', message: fn (int $failureCount): string => trans_choice(':count ürünün aboneliği olan boyu var; arşivleyin.', $failureCount, ['count' => $failureCount]));

                                    return;
                                }

                                $product->delete();
                            });
                        }),
                ]),
            ]);
    }

    /** Units over the sizes whose stock is counted; null when none is. */
    public static function stockTotal(Product $product): ?int
    {
        $counted = $product->variants->whereNotNull('stock');

        return $counted->isEmpty() ? null : (int) $counted->sum('stock');
    }

    /** Red: a size sold out; amber: a size at or below its threshold; green otherwise. */
    public static function stockColor(Product $product): string
    {
        $counted = $product->variants->whereNotNull('stock');

        return match (true) {
            $counted->isEmpty() => 'gray',
            $counted->contains(fn (ProductVariant $variant): bool => $variant->is_sold_out) => 'danger',
            $counted->contains(fn (ProductVariant $variant): bool => $variant->is_low_stock) => 'warning',
            default => 'success',
        };
    }
}
