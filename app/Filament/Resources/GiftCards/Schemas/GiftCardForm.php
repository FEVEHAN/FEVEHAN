<?php

namespace App\Filament\Resources\GiftCards\Schemas;

use App\Domain\Product\GiftCardOptions;
use App\Models\GiftCard;
use Carbon\CarbonInterface;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Only the recipient, the day a waiting card goes out and the last day
 * change in the panel; the amount and the balance move with orders and
 * refunds alone.
 */
class GiftCardForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Alıcı'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('recipient_name')
                            ->label(__('Alıcı Adı'))
                            ->maxLength(120),
                        TextInput::make('recipient_email')
                            ->label(__('Alıcı E-postası'))
                            ->email()
                            ->maxLength(255),
                        TextInput::make('recipient_phone')
                            ->label(__('Alıcı Telefonu'))
                            ->tel()
                            ->regex('/^\+?[0-9 ()-]{10,20}$/')
                            ->maxLength(20)
                            ->helperText(__('Kart gönderilince alıcıya kısa bir SMS gider.')),
                        DatePicker::make('deliver_at')
                            ->label(__('Gönderim Tarihi'))
                            ->visible(fn (GiftCard $record): bool => $record->isAwaitingDelivery())
                            ->minDate(fn (GiftCard $record): CarbonInterface => $record->deliver_at?->isPast() === true ? $record->deliver_at->startOfDay() : today())
                            ->maxDate(fn (): CarbonInterface => GiftCardOptions::make()->lastSendDate())
                            ->helperText(fn (): string => GiftCardOptions::make()->sendDateHint()),
                        DatePicker::make('expires_at')
                            ->label(__('Son Kullanma'))
                            ->required()
                            ->minDate(today())
                            ->helperText(__('Tutar ve bakiye burada değişmez.')),
                    ]),
            ]);
    }
}
