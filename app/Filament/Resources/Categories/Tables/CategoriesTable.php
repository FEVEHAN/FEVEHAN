<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Shared\MissingTranslationFilter;
use App\Filament\Support\BulkUndo;
use App\Filament\Support\DeleteGuard;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Toggles;
use App\Filament\Support\Trash;
use App\Models\Category;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('parent')->withCount(['products', 'children']))
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw('coalesce(parent_id, id)')
                ->orderByRaw('parent_id is not null')
                ->orderBy('sort'))
            ->reorderable('sort')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->label(__('Kategori'))
                    ->state(fn (Category $record): string => $record->parent !== null
                        ? $record->parent->translate('name', 'tr').' › '.$record->translate('name', 'tr')
                        : (string) $record->translate('name', 'tr'))
                    ->weight(fn (Category $record): ?string => $record->parent_id === null ? 'semibold' : null)
                    ->description(fn (Category $record): string => '/'.$record->rootPath('tr').'/'),
                TextColumn::make('products_count')->label(__('Ürün'))->numeric()->alignEnd(),
                TextColumn::make('children_count')->label(__('Alt Kategori'))->numeric()->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                Toggles::column(CategoryResource::class, 'is_active', __('Görünür')),
                TextColumn::make('sort')->label(__('Sıralama'))->numeric()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label(__('Güncellenme'))->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Trash::filter(),
                ...MissingTranslationFilter::all(),
                TernaryFilter::make('is_active')->label(__('Görünür')),
                SelectFilter::make('level')
                    ->label(__('Düzey'))
                    ->options(['root' => __('Ana Kategori'), 'child' => __('Alt Kategori')])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'root' => $query->whereNull('parent_id'),
                        'child' => $query->whereNotNull('parent_id'),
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
                    ...Trash::bulkActions(),
                    BulkAction::make('activate')
                        ->label(__('Görünür Yap'))
                        ->icon(Heroicon::OutlinedEye)
                        ->authorize(fn (): bool => CategoryResource::allows('update'))
                        ->action(BulkUndo::wrap(['is_active'], ':count kategori görünür yapıldı.', fn (Collection $records): int => $records->each(fn (Category $category) => $category->update(['is_active' => true]))->count()))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('deactivate')
                        ->label(__('Gizle'))
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->requiresConfirmation()
                        ->authorize(fn (): bool => CategoryResource::allows('update'))
                        ->action(BulkUndo::wrap(['is_active'], ':count kategori gizlendi.', fn (Collection $records): int => $records->each(fn (Category $category) => $category->update(['is_active' => false]))->count()))
                        ->deselectRecordsAfterCompletion(),
                    DeleteGuard::bulk(DeleteBulkAction::make(), CategoryResource::deletionBlocker(...)),
                ]),
            ]);
    }
}
