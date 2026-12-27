<?php

namespace App\Filament\Resources\NewsletterSubscribers\Schemas;

use App\Filament\Resources\NewsletterSubscribers\NewsletterSubscriberResource;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\Fields;
use App\Models\NewsletterSubscriber;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

/** The subscriber in the list's “Görüntüle” window; the token never shows. */
class NewsletterSubscriberInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('email')
                    ->label(__('E-posta'))
                    ->copyable(),
                TextEntry::make('first_name')
                    ->label(__('Ad'))
                    ->placeholder(__('Yok')),
                TextEntry::make('status')
                    ->label(__('Durum'))
                    ->badge()
                    ->state(fn (NewsletterSubscriber $record): string => NewsletterSubscriberResource::status($record)[0])
                    ->color(fn (NewsletterSubscriber $record): string => NewsletterSubscriberResource::status($record)[1]),
                TextEntry::make('locale')
                    ->label(__('Dil'))
                    ->formatStateUsing(fn (string $state): string => Fields::localeLabel($state)),
                TextEntry::make('source')
                    ->label(__('Kaynak'))
                    ->formatStateUsing(fn (?string $state): ?string => NewsletterSubscriberResource::sourceLabel($state))
                    ->placeholder(__('Yok')),
                TextEntry::make('interests')
                    ->label(__('İlgi Alanları'))
                    ->state(fn (NewsletterSubscriber $record): ?string => filled($record->interests) ? implode(', ', (array) $record->interests) : null)
                    ->placeholder(__('Yok')),
                TextEntry::make('consented_at')
                    ->label(__('İzin Tarihi'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok')),
                TextEntry::make('confirmed_at')
                    ->label(__('Onay Tarihi'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->placeholder(__('Onaylanmadı')),
                TextEntry::make('unsubscribed_at')
                    ->label(__('Ayrılma Tarihi'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok')),
                TextEntry::make('ip_address')
                    ->label(__('IP Adresi'))
                    ->helperText(__('İznin verildiği adres; izin kanıtı olarak saklanır.'))
                    ->placeholder(__('Yok')),
                TextEntry::make('user.full_name')
                    ->label(__('Müşteri Hesabı'))
                    ->state(fn (NewsletterSubscriber $record): ?string => $record->user !== null
                        ? $record->user->full_name.' · '.$record->user->customer_number
                        : null)
                    ->placeholder(__('Hesap yok')),
            ]);
    }
}
