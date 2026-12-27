<?php

namespace App\Filament\Resources\GiftCards\Schemas;

use App\Filament\Resources\GiftCards\GiftCardResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Shared\Display;
use App\Models\GiftCard;
use App\Models\Order;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

/**
 * The gift card page (docs/40-blueprints/gift-cards.md › Görüntüleme).
 * The full code shows only here; the token never does.
 */
class GiftCardInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Kart'))
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('code')
                            ->label(__('Kod'))
                            ->fontFamily(FontFamily::Mono)
                            ->weight('medium')
                            ->copyable(),
                        TextEntry::make('status')
                            ->label(__('Durum'))
                            ->badge()
                            ->state(fn (GiftCard $record): string => GiftCardResource::status($record)[0])
                            ->color(fn (GiftCard $record): string => GiftCardResource::status($record)[1]),
                        TextEntry::make('expires_at')
                            ->label(__('Son Kullanma'))
                            ->formatStateUsing(fn (mixed $state): ?string => Display::date($state))
                            ->color(fn (GiftCard $record): ?string => $record->is_expired ? 'danger' : null),
                        TextEntry::make('initial_amount')
                            ->label(__('İlk Tutar'))
                            ->formatStateUsing(fn (int $state): string => Display::money($state)),
                        TextEntry::make('balance')
                            ->label(__('Bakiye'))
                            ->weight('medium')
                            ->formatStateUsing(fn (int $state): string => Display::money($state)),
                        TextEntry::make('order')
                            ->label(__('Satın Alındığı Sipariş'))
                            ->state(fn (GiftCard $record): ?string => self::order($record)?->number)
                            ->fontFamily(FontFamily::Mono)
                            ->url(fn (GiftCard $record): ?string => self::orderUrl(self::order($record)))
                            ->placeholder(__('İade alacağı')),
                        TextEntry::make('closed_at')
                            ->label(__('Kapatıldı'))
                            ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                            ->visible(fn (GiftCard $record): bool => $record->closed_at !== null),
                    ]),
                Section::make(__('Alıcı ve Gönderen'))
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('recipient_name')
                            ->label(__('Alıcı'))
                            ->placeholder(__('Yok')),
                        TextEntry::make('recipient_email')
                            ->label(__('Alıcı E-postası'))
                            ->copyable()
                            ->columnSpan(['default' => 1, 'sm' => 2])
                            ->placeholder(__('Yok')),
                        TextEntry::make('recipient_phone')
                            ->label(__('Alıcı Telefonu'))
                            ->copyable()
                            ->placeholder(__('Yok')),
                        TextEntry::make('sender_name')
                            ->label(__('Gönderen'))
                            ->placeholder(__('Yok')),
                        TextEntry::make('deliver_at')
                            ->label(__('Gönderim Tarihi'))
                            ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                            ->placeholder(__('Hemen')),
                        TextEntry::make('delivered_at')
                            ->label(__('Gönderildi'))
                            ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                            ->placeholder(__('Gönderilmedi')),
                        TextEntry::make('user.full_name')
                            ->label(__('Hesabına Ekleyen'))
                            ->helperText(fn (GiftCard $record): ?string => $record->user !== null
                                ? __('Müşteri no: :number', ['number' => $record->user->customer_number])
                                : null)
                            ->placeholder(__('Henüz eklenmedi')),
                        TextEntry::make('message')
                            ->label(__('Mesaj'))
                            ->placeholder(__('Mesaj yok'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    private static function order(GiftCard $card): ?Order
    {
        return $card->orderItem?->order;
    }

    private static function orderUrl(?Order $order): ?string
    {
        if ($order === null || ! class_exists(OrderResource::class) || ! OrderResource::canView($order)) {
            return null;
        }

        return OrderResource::getUrl('view', ['record' => $order]);
    }
}
