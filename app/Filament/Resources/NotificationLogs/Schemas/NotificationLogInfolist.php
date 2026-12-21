<?php

namespace App\Filament\Resources\NotificationLogs\Schemas;

use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\NotificationLogs\NotificationLogResource;
use App\Filament\Resources\NotificationLogs\Support\LogDetails;
use App\Filament\Resources\Shared\Display;
use App\Models\NotificationLog;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class NotificationLogInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('template')
                    ->label(__('Şablon'))
                    ->formatStateUsing(fn (?string $state): ?string => LogDetails::template($state)),
                TextEntry::make('channel')
                    ->label(__('Kanal'))
                    ->formatStateUsing(fn (?string $state): ?string => LogDetails::channel($state)),
                TextEntry::make('recipient')
                    ->label(__('Alıcı'))
                    ->state(fn (NotificationLog $record): ?string => LogDetails::recipient($record))
                    ->copyable()
                    ->placeholder(__('Yok')),
                TextEntry::make('status')
                    ->label(__('Durum'))
                    ->badge(),
                TextEntry::make('created_at')
                    ->label(__('Oluşturuldu'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state)),
                TextEntry::make('sent_at')
                    ->label(__('Gönderildi'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok')),
                TextEntry::make('related')
                    ->label(__('İlgili Kayıt'))
                    ->state(fn (NotificationLog $record): ?string => NotificationLogResource::recordNumber($record))
                    ->url(fn (NotificationLog $record): ?string => LogDetails::relatedUrl($record))
                    ->placeholder(__('Yok')),
                TextEntry::make('user.full_name')
                    ->label(__('Müşteri Hesabı'))
                    ->placeholder(__('Hesapsız'))
                    ->url(fn (NotificationLog $record): ?string => InboxLinks::customer($record->user)),
                KeyValueEntry::make('meta_rows')
                    ->label(__('Ayrıntılar'))
                    ->keyLabel(__('Alan'))
                    ->valueLabel(__('Değer'))
                    ->state(fn (NotificationLog $record): array => LogDetails::meta($record))
                    ->placeholder(__('Yok'))
                    ->columnSpanFull(),
            ]);
    }
}
