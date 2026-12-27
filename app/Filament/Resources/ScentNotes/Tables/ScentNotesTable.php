<?php

namespace App\Filament\Resources\ScentNotes\Tables;

use App\Enums\NoteTier;
use App\Filament\Resources\ScentNotes\ScentNoteResource;
use App\Filament\Resources\Shared\MissingTranslationFilter;
use App\Filament\Support\BulkUndo;
use App\Filament\Support\DeleteGuard;
use App\Filament\Support\Options;
use App\Filament\Support\StorefrontAction;
use App\Models\ScentNote;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ScentNotesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('scentFamily')->withCount('products'))
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('name->tr'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Nota'))
                    ->state(fn (ScentNote $record): string => (string) $record->translate('name', 'tr'))
                    ->description(fn (ScentNote $record): string => '/'.$record->translate('slug', 'tr').'/')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query): Builder => $query
                        ->where('slug->tr', 'like', '%'.str($search)->slug('-', 'tr').'%')
                        ->orWhere('slug->en', 'like', '%'.str($search)->slug().'%')))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('name->tr', $direction)),
                TextColumn::make('scentFamily')
                    ->label(__('Koku'))
                    ->state(fn (ScentNote $record): ?string => $record->scentFamily?->translate('name', 'tr'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('tier')->label(__('Katman'))->formatStateUsing(fn (int $state): string => NoteTier::fromIndex($state)->label()),
                TextColumn::make('products_count')->label(__('Ürün'))->numeric()->alignEnd(),
                IconColumn::make('has_page')
                    ->label(__('Uzun Sayfa'))
                    ->state(fn (ScentNote $record): bool => filled($record->getTranslations('content')['tr'] ?? null))
                    ->boolean(),
                IconColumn::make('is_published')->label(__('Yayında'))->boolean(),
                TextColumn::make('updated_at')->label(__('Güncellenme'))->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                ...MissingTranslationFilter::all(),
                SelectFilter::make('scent_family_id')->label(__('Koku'))->options(fn (): array => Options::scentFamilies()),
                SelectFilter::make('tier')->label(__('Katman'))->options([0 => NoteTier::Top->label(), 1 => NoteTier::Heart->label(), 2 => NoteTier::Base->label()]),
                TernaryFilter::make('is_published')->label(__('Yayında')),
                TernaryFilter::make('has_page')
                    ->label(__('Uzun Sayfa'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('content->tr'),
                        false: fn (Builder $query): Builder => $query->whereNull('content->tr'),
                    ),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                StorefrontAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publish')
                        ->label(__('Yayınla'))
                        ->icon(Heroicon::OutlinedEye)
                        ->authorize(fn (): bool => ScentNoteResource::allows('update'))
                        ->action(BulkUndo::wrap(['is_published'], ':count koku notası yayınlandı.', fn (Collection $records): int => $records->each(fn (ScentNote $note) => $note->update(['is_published' => true]))->count()))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('unpublish')
                        ->label(__('Yayından Kaldır'))
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->requiresConfirmation()
                        ->authorize(fn (): bool => ScentNoteResource::allows('update'))
                        ->action(BulkUndo::wrap(['is_published'], ':count koku notası yayından kaldırıldı.', fn (Collection $records): int => $records->each(fn (ScentNote $note) => $note->update(['is_published' => false]))->count()))
                        ->deselectRecordsAfterCompletion(),
                    DeleteGuard::bulk(DeleteBulkAction::make(), ScentNoteResource::deletionBlocker(...)),
                ]),
            ]);
    }
}
