<?php

namespace App\Filament\Resources\CorporateQuotes\Schemas;

use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\CorporateQuotes\CorporateQuoteResource;
use App\Filament\Resources\CorporateQuotes\Support\QuoteDetails;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\Fields;
use App\Models\CorporateQuote;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class CorporateQuoteInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make(__('Talep'))
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('company')
                            ->label(__('Firma'))
                            ->columnSpanFull(),
                        TextEntry::make('quantity')
                            ->label(__('Adet'))
                            ->formatStateUsing(fn (?int $state): string => number_text((int) $state)),
                        TextEntry::make('tier')
                            ->label(__('Kademe'))
                            ->state(fn (CorporateQuote $record): string => QuoteDetails::tier($record)),
                        TextEntry::make('budget_per_person')
                            ->label(__('Kişi Başı Bütçe'))
                            ->formatStateUsing(fn (?int $state): string => Display::money($state))
                            ->placeholder(__('Yok')),
                        TextEntry::make('total_budget')
                            ->label(__('Toplam Bütçe'))
                            ->state(fn (CorporateQuote $record): ?string => $record->budget_per_person !== null
                                ? Display::money($record->budget_per_person * $record->quantity)
                                : null)
                            ->placeholder(__('Yok')),
                        TextEntry::make('delivery_date')
                            ->label(__('Teslim Tarihi'))
                            ->formatStateUsing(fn ($state): ?string => Display::date($state))
                            ->placeholder(__('Yok')),
                        IconEntry::make('logo_print')
                            ->label(__('Logo Baskısı'))
                            ->boolean(),
                        TextEntry::make('products')
                            ->label(__('Ürünler'))
                            ->state(fn (CorporateQuote $record): array => QuoteDetails::products($record))
                            ->bulleted()
                            ->placeholder(__('Yok'))
                            ->columnSpanFull(),
                        TextEntry::make('message')
                            ->label(__('Mesaj'))
                            ->extraAttributes(['class' => 'whitespace-pre-line'])
                            ->placeholder(__('Yok'))
                            ->columnSpanFull(),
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
                            ->visible(fn (): bool => CorporateQuoteResource::allows('viewIpAddress')),
                    ]),
                Section::make(__('İletişim'))
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')
                            ->label(__('Yetkili')),
                        TextEntry::make('email')
                            ->label(__('E-posta'))
                            ->copyable()
                            ->url(fn (CorporateQuote $record): string => 'mailto:'.$record->email),
                        TextEntry::make('phone')
                            ->label(__('Telefon'))
                            ->placeholder(__('Yok')),
                        TextEntry::make('user.full_name')
                            ->label(__('Müşteri Hesabı'))
                            ->placeholder(__('Hesapsız'))
                            ->url(fn (CorporateQuote $record): ?string => InboxLinks::customer($record->user)),
                        IconEntry::make('marketing_consent')
                            ->label(__('Ticari İleti İzni'))
                            ->boolean(),
                        TextEntry::make('locale')
                            ->label(__('Dil'))
                            ->formatStateUsing(fn (?string $state): ?string => filled($state) ? Fields::localeLabel($state) : $state),
                    ]),
            ]);
    }
}
