<?php

namespace App\Filament\Resources\Customers\Schemas;

use App\Filament\Resources\Shared\Display;
use App\Filament\Support\Fields;
use App\Models\User;
use App\Support\Localization\Locales;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

/**
 * The customer page (docs/40-blueprints/customers.md › Görüntüleme): the
 * profile, the points account and the consents; orders, points, coupons,
 * addresses and notes follow as tabs.
 */
class CustomerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make(__('Profil'))
                    ->columns(2)
                    ->columnSpan(['default' => 'full', 'xl' => 2])
                    ->schema([
                        TextEntry::make('customer_number')
                            ->label(__('Müşteri No'))
                            ->fontFamily(FontFamily::Mono)
                            ->copyable(),
                        TextEntry::make('full_name')
                            ->label(__('Ad Soyad')),
                        TextEntry::make('email')
                            ->label(__('E-posta'))
                            ->copyable()
                            ->helperText(fn (User $record): string => $record->email_verified_at !== null ? __('Doğrulandı.') : __('Doğrulanmadı.')),
                        TextEntry::make('phone')
                            ->label(__('Telefon'))
                            ->copyable()
                            ->placeholder(__('Yok'))
                            ->helperText(fn (User $record): ?string => $record->phone === null ? null
                                : ($record->phone_verified_at !== null ? __('Doğrulandı.') : __('Doğrulanmadı.'))),
                        TextEntry::make('locale')
                            ->label(__('Dil'))
                            ->formatStateUsing(fn (?string $state): string => Fields::localeLabel($state ?: Locales::DEFAULT)),
                        TextEntry::make('birth_date')
                            ->label(__('Doğum Günü'))
                            ->formatStateUsing(fn ($state): ?string => Display::date($state))
                            ->placeholder(__('Yok')),
                        TextEntry::make('created_at')
                            ->label(__('Kayıt'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state)),
                        TextEntry::make('last_login_at')
                            ->label(__('Son Giriş'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                            ->placeholder(__('Hiç giriş yapmadı')),
                        TextEntry::make('referral_code')
                            ->label(__('Davet Kodu'))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder(__('Yok')),
                        TextEntry::make('referredBy.full_name')
                            ->label(__('Davet Eden'))
                            ->placeholder(__('Yok')),
                        TextEntry::make('deletion_requested_at')
                            ->label(__('Hesap Silme Talebi'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                            ->helperText(fn (User $record): ?string => $record->deletion_reason)
                            ->color('danger')
                            ->visible(fn (User $record): bool => $record->deletion_requested_at !== null)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('Sadakat'))
                    ->columnSpan(['default' => 'full', 'xl' => 1])
                    ->schema([
                        TextEntry::make('loyaltyAccount.tier')
                            ->label(__('Seviye'))
                            ->badge()
                            ->placeholder(__('Üye')),
                        TextEntry::make('loyaltyAccount.balance_available')
                            ->label(__('Kullanılabilir Puan'))
                            ->formatStateUsing(fn (?int $state): string => trans_choice(':points puan (:value)', (int) $state, [
                                'points' => number_text((int) $state),
                                'value' => Display::money((int) $state * (int) config('loyalty.point_value')),
                            ]))
                            ->placeholder('0'),
                        TextEntry::make('loyaltyAccount.balance_pending')
                            ->label(__('Bekleyen Puan'))
                            ->formatStateUsing(fn (?int $state): string => number_text((int) $state))
                            ->placeholder('0'),
                        TextEntry::make('loyaltyAccount.spend_12m')
                            ->label(__('Son 12 Ay Harcama'))
                            ->formatStateUsing(fn (?int $state): string => Display::money((int) $state))
                            ->placeholder(Display::money(0)),
                        TextEntry::make('loyaltyAccount.tier_valid_until')
                            ->label(__('Seviye Geçerliliği'))
                            ->formatStateUsing(fn ($state): ?string => Display::date($state))
                            ->placeholder(__('Yok')),
                    ]),
                Section::make(__('İletişim İzinleri'))
                    ->description(__('Ticari elektronik ileti izinleri; panelden verilmez, yalnız geri çekilir.'))
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->columnSpanFull()
                    ->schema([
                        IconEntry::make('marketing_email')
                            ->label(__('E-posta'))
                            ->boolean(),
                        IconEntry::make('marketing_sms')
                            ->label(__('SMS'))
                            ->boolean(),
                        IconEntry::make('marketing_phone')
                            ->label(__('Telefon'))
                            ->boolean(),
                        TextEntry::make('marketing_consented_at')
                            ->label(__('İzin Tarihi'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                            ->placeholder(__('Yok')),
                    ]),
            ]);
    }
}
