<?php

namespace App\Filament\Resources\Subscriptions\Schemas;

use App\Domain\Subscriptions\SubscriptionManager;
use App\Filament\Resources\Shared\Display;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Models\Subscription;
use App\Support\Format;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

/** The subscription page (docs/40-blueprints/subscriptions.md › Görüntüleme). */
class SubscriptionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Abonelik'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('number')
                            ->label(__('Numara'))
                            ->fontFamily(FontFamily::Mono)
                            ->weight('medium')
                            ->copyable(),
                        TextEntry::make('status')
                            ->label(__('Durum'))
                            ->badge(),
                        TextEntry::make('customer')
                            ->label(__('Müşteri'))
                            ->state(fn (Subscription $record): ?string => $record->user !== null
                                ? implode(' · ', array_filter([$record->user->full_name, $record->user->email, $record->user->customer_number]))
                                : null)
                            ->placeholder(__('Yok')),
                        TextEntry::make('product')
                            ->label(__('Ürün'))
                            ->state(fn (Subscription $record): string => SubscriptionResource::productText($record)),
                        TextEntry::make('quantity')
                            ->label(__('Adet'))
                            ->formatStateUsing(fn (int $state): string => number_text($state)),
                        TextEntry::make('interval_months')
                            ->label(__('Sıklık'))
                            ->formatStateUsing(fn (Subscription $record): string => $record->interval_label),
                        TextEntry::make('discount')
                            ->label(__('Abonelik İndirimi'))
                            ->formatStateUsing(fn (int $state): string => Format::percent($state)),
                        TextEntry::make('price')
                            ->label(__('Teslimat Başı Tutar'))
                            ->state(fn (Subscription $record): ?string => $record->variant !== null
                                ? Display::money($record->unit_price * $record->quantity)
                                : null)
                            ->placeholder(__('Yok')),
                        TextEntry::make('paymentMethod.label')
                            ->label(__('Ödeme Yöntemi'))
                            ->state(fn (Subscription $record): ?string => $record->paymentMethod?->label)
                            ->placeholder(__('Kayıtlı kart yok')),
                    ]),
                Section::make(__('Takvim'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('started_at')
                            ->label(__('Başlangıç'))
                            ->formatStateUsing(fn (mixed $state): ?string => Display::date($state))
                            ->placeholder(__('Yok')),
                        TextEntry::make('next_delivery_at')
                            ->label(__('Sonraki Teslimat'))
                            ->formatStateUsing(fn (mixed $state): ?string => Display::date($state))
                            ->placeholder(__('Yok')),
                        TextEntry::make('paused_until')
                            ->label(__('Duraklatma Bitişi'))
                            ->formatStateUsing(fn (mixed $state): ?string => Display::date($state))
                            ->placeholder(__('Yok')),
                        TextEntry::make('cancelled_at')
                            ->label(__('İptal Tarihi'))
                            ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                            ->placeholder(__('Yok')),
                        TextEntry::make('cancel_reason')
                            ->label(__('İptal Gerekçesi'))
                            ->formatStateUsing(fn (?string $state): ?string => SubscriptionManager::cancelReasonText($state))
                            ->placeholder(__('Yok'))
                            ->columnSpan(2),
                    ]),
                Section::make(__('Teslimat Adresi'))
                    ->schema([
                        TextEntry::make('address')
                            ->label(__('Adres'))
                            ->hiddenLabel()
                            ->state(fn (Subscription $record): ?array => $record->address !== null
                                ? array_values(array_filter([$record->address->full_name, ...$record->address->lines()]))
                                : null)
                            ->listWithLineBreaks()
                            ->placeholder(__('Adres yok')),
                    ]),
            ]);
    }
}
