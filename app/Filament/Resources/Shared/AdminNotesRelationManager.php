<?php

namespace App\Filament\Resources\Shared;

use App\Enums\UserRole;
use App\Models\AdminNote;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/**
 * Internal notes on any record with an adminNotes() relation (order,
 * customer, return, inbox message). Anyone who may view the record may
 * add a note; only its author or an administrator may delete it. Notes
 * are never edited: the trail stays as written.
 */
class AdminNotesRelationManager extends RelationManager
{
    protected static string $relationship = 'adminNotes';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Notlar');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $pageClass::getResource()::canView($ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Textarea::make('body')
                    ->label(__('Not'))
                    ->required()
                    ->maxLength(2000)
                    ->rows(4)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('body')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('author'))
            ->modelLabel(__('Not'))
            ->pluralModelLabel(__('Notlar'))
            ->columns([
                TextColumn::make('body')
                    ->label(__('Not'))
                    ->wrap(),
                TextColumn::make('author.full_name')
                    ->label(__('Yazan'))
                    ->placeholder(__('Sistem')),
                TextColumn::make('created_at')
                    ->label(__('Tarih'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state)),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading(__('Henüz not yok'))
            ->headerActions([
                CreateAction::make()
                    ->label(__('Not Ekle'))
                    ->modalHeading(__('Not Ekle'))
                    ->createAnother(false)
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'user_id' => auth()->id()]),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->authorize(fn (AdminNote $record): bool => self::isAuthorOrAdmin($record)),
            ]);
    }

    /** A status action on the page wrote a note: show it without a reload. */
    #[On('admin-notes-updated')]
    public function refreshNotes(): void
    {
        $this->resetTable();
    }

    private static function isAuthorOrAdmin(AdminNote $note): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->is_admin
            && ($note->user_id === $user->getKey() || $user->role === UserRole::Admin);
    }
}
