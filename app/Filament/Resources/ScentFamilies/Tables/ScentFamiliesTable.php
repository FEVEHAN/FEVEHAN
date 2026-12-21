<?php

namespace App\Filament\Resources\ScentFamilies\Tables;

use App\Filament\Resources\ScentFamilies\ScentFamilyResource;
use App\Filament\Support\DeleteGuard;
use App\Filament\Support\StorefrontAction;
use App\Models\ScentFamily;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ScentFamiliesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount(['products', 'scentNotes']))
            ->defaultSort('sort')
            ->reorderable('sort')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->label(__('Koku'))
                    ->state(fn (ScentFamily $record): string => (string) $record->translate('name', 'tr'))
                    ->description(fn (ScentFamily $record): string => '/'.$record->translate('slug', 'tr').'/'),
                TextColumn::make('products_count')->label(__('Ürün'))->numeric()->alignEnd(),
                TextColumn::make('scent_notes_count')->label(__('Nota'))->numeric()->alignEnd(),
                TextColumn::make('sort')->label(__('Sıralama'))->numeric()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('has_products')->label(__('Ürünü olanlar'))->toggle()->query(fn (Builder $query): Builder => $query->has('products')),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                StorefrontAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteGuard::bulk(DeleteBulkAction::make(), ScentFamilyResource::deletionBlocker(...)),
                ]),
            ]);
    }
}
