<?php

namespace App\Filament\Resources\Newsletters\Tables;

use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Filament\Resources\Newsletters\Schemas\NewsletterInfolist;
use App\Filament\Resources\Newsletters\Support\NewsletterActions;
use App\Filament\Resources\Shared\Display;
use App\Models\Newsletter;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NewslettersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount(['logs as sent_count' => fn (Builder $query) => $query->where('status', 'sent')]))
            ->recordUrl(fn (Newsletter $record): string => NewsletterResource::getUrl($record->isDraft() ? 'edit' : 'view', ['record' => $record]))
            ->columns([
                TextColumn::make('subject')->label(__('Konu'))->searchable()->wrap(),
                TextColumn::make('audiences')
                    ->label(__('Kime'))
                    ->state(fn (Newsletter $record): string => NewsletterInfolist::audiences($record))
                    ->wrap(),
                TextColumn::make('status')->label(__('Durum'))->badge(),
                TextColumn::make('sent_count')
                    ->label(__('Gönderilen'))
                    ->state(fn (Newsletter $record): ?string => $record->started_at === null ? null : number_text((int) $record->sent_count).' / '.number_text($record->recipients_total))
                    ->placeholder(__('Yok')),
                TextColumn::make('moment')
                    ->label(__('Zaman'))
                    ->state(fn (Newsletter $record): ?string => Display::dateTime($record->started_at ?? $record->scheduled_at))
                    ->placeholder(__('Yok')),
                TextColumn::make('updated_at')
                    ->label(__('Güncellendi'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                ViewAction::make()->visible(fn (Newsletter $record): bool => ! $record->isDraft()),
                EditAction::make(),
                NewsletterActions::duplicate(),
                DeleteAction::make(),
            ])
            ->emptyStateHeading(__('Henüz bülten yok'))
            ->emptyStateDescription(__('İlk bülteninizi yazın; siz “Gönder” demeden kimseye gitmez.'));
    }
}
