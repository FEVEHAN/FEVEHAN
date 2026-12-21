<?php

namespace App\Filament\Resources\GiftCards\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Only the recipient and the last day change in the panel; the amount and
 * the balance move with orders and refunds alone.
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
                        DatePicker::make('expires_at')
                            ->label(__('Son Kullanma'))
                            ->required()
                            ->minDate(today())
                            ->helperText(__('Tutar ve bakiye burada değişmez.')),
                    ]),
            ]);
    }
}
