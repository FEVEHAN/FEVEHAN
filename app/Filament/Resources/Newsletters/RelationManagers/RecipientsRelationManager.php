<?php

namespace App\Filament\Resources\Newsletters\RelationManagers;

use App\Enums\NotificationStatus;
use App\Filament\Resources\NotificationLogs\Support\LogDetails;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\CatalogRoles;
use App\Models\Newsletter;
use App\Models\NotificationLog;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Who got the newsletter, who did not and why; addresses, so for the administrator only. */
class RecipientsRelationManager extends RelationManager
{
    protected static string $relationship = 'logs';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Alıcılar');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Newsletter && $ownerRecord->started_at !== null && CatalogRoles::has(CatalogRoles::ADMIN);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('email')->label(__('E-posta'))->searchable()->copyable(),
                TextColumn::make('status')->label(__('Durum'))->badge(),
                TextColumn::make('sent_at')
                    ->label(__('Gönderildi'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok'))
                    ->sortable(),
                TextColumn::make('problem')
                    ->label(__('Neden ya da Hata'))
                    ->state(fn (NotificationLog $record): ?string => LogDetails::problem($record))
                    ->placeholder(__('Yok')),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Durum'))->options(NotificationStatus::class),
            ]);
    }
}
