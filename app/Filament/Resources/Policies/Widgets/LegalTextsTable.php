<?php

namespace App\Filament\Resources\Policies\Widgets;

use App\Filament\Resources\Pages\Tables\PagesTable;
use App\Filament\Resources\Policies\PolicyResource;
use App\Filament\Resources\Shared\MissingTranslationFilter;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use App\Models\Page;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** One card of legal texts: the pages with the given keys, with the columns of the page list. */
abstract class LegalTextsTable extends TableWidget
{
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    /** @return list<string> */
    abstract protected function keys(): array;

    abstract protected function title(): string;

    abstract protected function description(): string;

    public static function canView(): bool
    {
        return PolicyResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading($this->title())
            ->description($this->description())
            ->modelLabel(PolicyResource::getModelLabel())
            ->pluralModelLabel($this->title())
            ->query(fn () => PolicyResource::getEloquentQuery()->whereIn('key', $this->keys()))
            ->defaultSort('key')
            ->paginated(false)
            ->columns(PagesTable::columns())
            ->filters([...MissingTranslationFilter::all(), Trash::filter()])
            ->recordUrl(fn (Page $record): string => PolicyResource::getUrl(PolicyResource::canEdit($record) ? 'edit' : 'view', ['record' => $record]))
            ->recordActions([
                Trash::restore()->authorize(fn (): bool => PolicyResource::allows('restore')),
                Trash::forceDelete()->authorize(fn (): bool => PolicyResource::allows('forceDelete')),
                ViewAction::make()->url(fn (Page $record): string => PolicyResource::getUrl('view', ['record' => $record])),
                EditAction::make()
                    ->url(fn (Page $record): string => PolicyResource::getUrl('edit', ['record' => $record]))
                    ->visible(fn (Page $record): bool => PolicyResource::canEdit($record)),
                StorefrontAction::make(fn (Page $record): ?string => PolicyResource::storefrontUrl($record)),
            ]);
    }
}
