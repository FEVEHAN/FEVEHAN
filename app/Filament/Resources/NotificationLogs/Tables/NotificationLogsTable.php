<?php

namespace App\Filament\Resources\NotificationLogs\Tables;

use App\Enums\NotificationStatus;
use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\NotificationLogs\NotificationLogResource;
use App\Filament\Resources\NotificationLogs\Support\LogDetails;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\LogCleaning;
use App\Models\NotificationLog;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NotificationLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Oluşturuldu'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->sortable(),
                TextColumn::make('template')
                    ->label(__('Şablon'))
                    ->formatStateUsing(fn (?string $state): ?string => LogDetails::template($state))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereIn('template', LogDetails::templatesMatching($search))),
                TextColumn::make('channel')
                    ->label(__('Kanal'))
                    ->formatStateUsing(fn (?string $state): ?string => LogDetails::channel($state))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('recipient')
                    ->label(__('Alıcı'))
                    ->state(fn (NotificationLog $record): ?string => LogDetails::recipient($record))
                    ->placeholder(__('Yok'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('email', 'like', '%'.$search.'%')),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge(),
                TextColumn::make('sent_at')
                    ->label(__('Gönderildi'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok'))
                    ->sortable(),
                TextColumn::make('problem')
                    ->label(__('Neden ya da Hata'))
                    ->state(fn (NotificationLog $record): ?string => LogDetails::problem($record))
                    ->tooltip(fn (NotificationLog $record): ?string => LogDetails::problem($record, limit: null))
                    ->placeholder(__('Yok'))
                    ->toggleable(),
                TextColumn::make('related')
                    ->label(__('İlgili Kayıt'))
                    ->state(fn (NotificationLog $record): ?string => NotificationLogResource::recordNumber($record))
                    ->url(fn (NotificationLog $record): ?string => LogDetails::relatedUrl($record))
                    ->placeholder(__('Yok'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('event_key', 'like', '%'.strtoupper($search).'%')),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('template')
                    ->label(__('Şablon'))
                    ->options(fn (): array => NotificationLog::query()
                        ->distinct()
                        ->orderBy('template')
                        ->pluck('template')
                        ->mapWithKeys(fn (string $template): array => [$template => (string) LogDetails::template($template)])
                        ->sort()
                        ->all())
                    ->searchable(),
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options(NotificationStatus::class)
                    ->multiple(),
                SelectFilter::make('channel')
                    ->label(__('Kanal'))
                    ->options(LogDetails::channelOptions()),
                InboxLinks::dateFilter(),
            ], layout: FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(4)
            ->recordActions([
                ViewAction::make()
                    ->label(__('Ayrıntılar'))
                    ->modalHeading(fn (NotificationLog $record): string => (string) LogDetails::template($record->template)),
                LogCleaning::line(NotificationLog::class),
                Action::make('preview')
                    ->label(__('Ön İzle'))
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->url(fn (NotificationLog $record): string => url('/_mail/'.rawurlencode($record->template)))
                    ->openUrlInNewTab()
                    ->visible(fn (NotificationLog $record): bool => app()->environment('local') && $record->channel === 'mail'),
            ])
            ->headerActions([LogCleaning::all(NotificationLog::class, NotificationLogResource::class)])
            ->toolbarActions([LogCleaning::selected(NotificationLog::class, NotificationLogResource::class)])
            ->emptyStateHeading(__('Bildirim kaydı yok'))
            ->emptyStateDescription(__('Mağazanın gönderdiği her e-posta ve SMS burada görünür.'));
    }
}
