<?php

namespace App\Filament\Resources\Customers\Schemas;

use App\Support\Localization\Locales;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * What the team may correct on a customer's account: the name, the
 * contact details, the language and the birthday. Passwords, consents and
 * points are not edited here (docs/40-blueprints/customers.md › Eylemler).
 */
class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Profil'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('first_name')
                            ->label(__('Ad'))
                            ->required()
                            ->maxLength(60),
                        TextInput::make('last_name')
                            ->label(__('Soyad'))
                            ->required()
                            ->maxLength(60),
                        TextInput::make('email')
                            ->label(__('E-posta'))
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('phone')
                            ->label(__('Telefon'))
                            ->tel()
                            ->regex('/^\+?[0-9 ()-]{10,20}$/')
                            ->maxLength(20),
                        Select::make('locale')
                            ->label(__('Dil'))
                            ->options(fn (): array => Locales::options())
                            ->required(),
                        DatePicker::make('birth_date')
                            ->label(__('Doğum Günü'))
                            ->native(false)
                            ->displayFormat('d.m.Y')
                            ->maxDate(now()->subYears(13)),
                    ]),
            ]);
    }
}
