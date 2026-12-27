<?php

namespace App\Filament\Resources\Pages\Tables;

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\ServicePages\ServicePageResource;
use App\Filament\Resources\Shared\MissingTranslationFilter;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use App\Models\Page;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotIn('key', Page::listedElsewhere()))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRaw(self::generalOrder(), Page::GENERAL)->orderBy('key'))
            ->checkIfRecordIsSelectableUsing(fn (Page $record): bool => ! in_array($record->key, Page::GENERAL, true))
            ->paginated(false)
            ->columns(array_map(
                fn (Column $column): Column => in_array($column->getName(), ['version', 'effective_at'], true) ? $column->toggleable(isToggledHiddenByDefault: true) : $column,
                self::columns(),
            ))
            ->filters([
                Trash::filter(),
                ...MissingTranslationFilter::all(),
                TernaryFilter::make('is_published')->label(__('Yayında')),
                TernaryFilter::make('legal')
                    ->label(__('Yasal Metin'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('version')->whereNotNull('effective_at'),
                        false: fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->whereNull('version')->orWhereNull('effective_at')),
                    ),
            ])
            ->recordActions([
                Trash::restore(),
                Trash::forceDelete(),
                ViewAction::make()->visible(fn (Page $record): bool => ! in_array($record->key, Page::GENERAL, true)),
                EditAction::make(),
                StorefrontAction::make(fn (Page $record): ?string => PageResource::storefrontUrl($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ...Trash::bulkActions(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** The service pages of the list first, in their order. */
    private static function generalOrder(): string
    {
        $cases = implode(' ', array_map(fn (int $position): string => "when ? then {$position}", array_keys(Page::GENERAL)));

        return "case key {$cases} else 99 end";
    }

    /** @return list<Column> */
    public static function columns(): array
    {
        return [
            TextColumn::make('title')
                ->label(__('Başlık'))
                ->state(fn (Page $record): string => PageResource::pageTitle($record))
                ->searchable(query: fn (Builder $query, string $search): Builder => $query->orWhereIn('key', ServicePageResource::keysLike($search, Page::query()->pluck('key')->all())))
                ->description(fn (Page $record): ?string => PageResource::storefrontUrl($record) !== null ? parse_url((string) PageResource::storefrontUrl($record), PHP_URL_PATH) : null),
            TextColumn::make('key')->label(__('Anahtar'))->fontFamily(FontFamily::Mono)->searchable()->sortable(),
            TextColumn::make('version')->label(__('Sürüm'))->toggleable(),
            TextColumn::make('effective_at')->label(__('Yürürlük'))->date('d.m.Y')->sortable(),
            IconColumn::make('is_published')->label(__('Yayında'))->boolean(),
            TextColumn::make('updated_at')->label(__('Güncellenme'))->since()->placeholder(__('Düzenlenmedi'))->sortable(),
        ];
    }
}
