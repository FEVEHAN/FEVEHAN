<?php

namespace App\Filament\Resources\Scents\Tables;

use App\Filament\Resources\Scents\ScentResource;
use App\Filament\Resources\Shared\MissingTranslationFilter;
use App\Filament\Support\DeleteGuard;
use App\Filament\Support\Options;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Toggles;
use App\Filament\Support\Trash;
use App\Models\Scent;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ScentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('scentFamily')->withCount('products'))
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('name->tr'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Koku Koleksiyonu'))
                    ->state(fn (Scent $record): string => (string) $record->translate('name', 'tr'))
                    ->description(fn (Scent $record): string => '/'.$record->translate('slug', 'tr').'/')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('slug->tr', 'like', '%'.str($search)->slug('-', 'tr').'%'))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('name->tr', $direction)),
                TextColumn::make('scentFamily')
                    ->label(__('Koku'))
                    ->state(fn (Scent $record): ?string => $record->scentFamily?->translate('name', 'tr'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('products_count')->label(__('Ürün'))->numeric()->alignEnd(),
                Toggles::column(ScentResource::class, 'is_active', __('Yayında')),
                TextColumn::make('listed')
                    ->label(__('Sitede'))
                    ->state(fn (Scent $record): string => $record->isListed() ? __('Görünüyor') : __('İkinci ürün türü gerekli'))
                    ->badge()
                    ->color(fn (Scent $record): string => $record->isListed() ? 'success' : 'warning'),
                TextColumn::make('updated_at')->label(__('Güncellenme'))->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Trash::filter(),
                ...MissingTranslationFilter::all(),
                SelectFilter::make('scent_family_id')->label(__('Koku'))->options(fn (): array => Options::scentFamilies()),
                TernaryFilter::make('is_active')->label(__('Yayında')),
            ])
            ->recordActions([
                Trash::restore(),
                Trash::forceDelete(),
                ViewAction::make(),
                EditAction::make(),
                StorefrontAction::make(fn (Scent $record): ?string => $record->isListed() ? $record->url : null),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ...Trash::bulkActions(),
                    DeleteGuard::bulk(DeleteBulkAction::make(), ScentResource::deletionBlocker(...)),
                ]),
            ]);
    }
}
