<?php

namespace App\Filament\Resources\Shared;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** The products of a category or a scent; a row opens the product page. Read only. */
class ProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Ürünler');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->products()->count();

        return $count > 0 ? number_text($count) : null;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return ProductResource::canViewAny();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('Ürün'))
                    ->state(fn (Product $record): string => (string) $record->translate('name', 'tr'))
                    ->searchable(query: fn ($query, string $search) => $query->where('name->tr', 'like', "%{$search}%")),
                TextColumn::make('status')->label(__('Durum'))->badge(),
                TextColumn::make('price')
                    ->label(__('Fiyat'))
                    ->state(fn (Product $record): ?string => $record->price !== null ? money($record->price) : null)
                    ->alignEnd(),
            ])
            ->recordUrl(fn (Product $record): ?string => ProductResource::canView($record) ? ProductResource::getUrl('view', ['record' => $record]) : null)
            ->emptyStateHeading(__('Henüz ürün yok'));
    }
}
