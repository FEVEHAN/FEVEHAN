<?php

namespace App\Filament\Resources\ContactRequests\Schemas;

use App\Domain\Content\ContactTopics;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\Fields;
use App\Models\ContactRequest;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class ContactRequestInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make(__('Mesaj'))
                    ->columnSpan(2)
                    ->schema([
                        TextEntry::make('topic')
                            ->label(__('Konu'))
                            ->formatStateUsing(fn (?string $state): ?string => ContactTopics::label($state) ?? $state),
                        TextEntry::make('message')
                            ->label(__('Mesaj'))
                            ->extraAttributes(['class' => 'whitespace-pre-line']),
                    ]),
                Section::make(__('Durum'))
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('status')
                            ->label(__('Durum'))
                            ->badge(),
                        TextEntry::make('created_at')
                            ->label(__('Alındı'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state)),
                        TextEntry::make('answered_at')
                            ->label(__('Yanıtlandı'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                            ->placeholder(__('Yok')),
                        TextEntry::make('ip_address')
                            ->label(__('IP Adresi'))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder(__('Yok'))
                            ->visible(fn (): bool => ContactRequestResource::allows('viewIpAddress')),
                    ]),
                Section::make(__('Gönderen'))
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')
                            ->label(__('Ad Soyad')),
                        TextEntry::make('email')
                            ->label(__('E-posta'))
                            ->copyable()
                            ->url(fn (ContactRequest $record): string => 'mailto:'.$record->email),
                        TextEntry::make('phone')
                            ->label(__('Telefon'))
                            ->placeholder(__('Yok')),
                        TextEntry::make('order_number')
                            ->label(__('Sipariş Numarası'))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder(__('Yok'))
                            ->url(fn (ContactRequest $record): ?string => InboxLinks::order($record->order_number)),
                        TextEntry::make('user.full_name')
                            ->label(__('Müşteri Hesabı'))
                            ->placeholder(__('Hesapsız'))
                            ->url(fn (ContactRequest $record): ?string => InboxLinks::customer($record->user)),
                        TextEntry::make('locale')
                            ->label(__('Dil'))
                            ->formatStateUsing(fn (?string $state): ?string => filled($state) ? Fields::localeLabel($state) : $state),
                    ]),
            ]);
    }
}
