<?php

namespace App\Filament\Resources\SearchLogs;

use App\Filament\Resources\SearchLogs\Pages\ListSearchLogs;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Support\CatalogRoles;
use App\Models\SearchLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Aramalar: what visitors searched in the last 90 days, one row per phrase
 * with how often and the most it found. "Sonuç bulunamadı" lists what the
 * catalog could not answer: new products, synonyms (Ayarlar › Mağaza) or
 * missing notes start there. No visitor data is kept (SearchLog).
 */
class SearchLogResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = SearchLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('Arama');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Aramalar');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Raporlar');
    }

    protected static function roleAbilities(): array
    {
        return ['viewAny' => CatalogRoles::EDITORS];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->reorder()
                ->selectRaw('min(id) as id, phrase, min(query) as query, count(*) as searches, max(results_count) as results, max(created_at) as last_at')
                ->groupBy('phrase'))
            ->defaultSort('searches', 'desc')
            ->columns([
                TextColumn::make('query')->label(__('Arama'))->searchable(query: fn (Builder $query, string $search): Builder => $query->where('phrase', 'like', '%'.$search.'%')),
                TextColumn::make('searches')->label(__('Kez'))->numeric()->alignEnd()->sortable(),
                TextColumn::make('results')->label(__('Bulunan'))->numeric()->alignEnd()->sortable()
                    ->badge()->color(fn (int $state): string => $state === 0 ? 'danger' : 'success'),
                TextColumn::make('last_at')->label(__('Son Arama'))->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                TernaryFilter::make('found')
                    ->label(__('Sonuç'))
                    ->placeholder(__('Hepsi'))
                    ->trueLabel(__('Sonuç bulunan'))
                    ->falseLabel(__('Sonuç bulunamadı'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereIn('phrase', SearchLog::query()->select('phrase')->where('results_count', '>', 0)),
                        false: fn (Builder $query): Builder => $query->whereNotIn('phrase', SearchLog::query()->select('phrase')->where('results_count', '>', 0)),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->paginated([25, 50, 100])
            ->recordUrl(null);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSearchLogs::route('/'),
        ];
    }
}
