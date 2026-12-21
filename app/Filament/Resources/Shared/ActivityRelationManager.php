<?php

namespace App\Filament\Resources\Shared;

use App\Filament\Support\ActivityDisplay;
use App\Filament\Support\CatalogRoles;
use App\Models\ActivityLog;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * "Geçmiş": the activity log of one record, newest first. Read only and
 * for the administrator, as the log itself is.
 */
class ActivityRelationManager extends RelationManager
{
    protected static string $relationship = 'activities';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Geçmiş');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return CatalogRoles::has(CatalogRoles::ADMIN);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Zaman'))->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('user.full_name')->label(__('Kişi'))->placeholder(__('Silinmiş kullanıcı')),
                TextColumn::make('event')
                    ->label(__('İşlem'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ActivityDisplay::event($state))
                    ->color(fn (string $state): string => ActivityDisplay::eventColor($state)),
                TextColumn::make('changes')
                    ->label(__('Değişenler'))
                    ->state(fn (ActivityLog $record): string => ActivityDisplay::summary($record))
                    ->wrap(),
            ])
            ->paginated([10, 25, 50])
            ->emptyStateHeading(__('Henüz bir değişiklik yok'));
    }
}
