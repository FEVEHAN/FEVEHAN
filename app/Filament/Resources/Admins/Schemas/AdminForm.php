<?php

namespace App\Filament\Resources\Admins\Schemas;

use App\Enums\UserRole;
use App\Filament\Resources\Admins\AdminResource;
use App\Models\User;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

/** A panel user: name, e-mail, role and password (docs/40-blueprints/admins.md › Form). */
class AdminForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Kişi'))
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
                            ->unique(ignoreRecord: true)
                            ->dehydrateStateUsing(fn (?string $state): string => mb_strtolower(trim((string) $state)))
                            ->columnSpanFull(),
                    ]),
                Section::make(__('Rol'))
                    ->columnSpanFull()
                    ->schema([
                        Radio::make('role')
                            ->hiddenLabel()
                            ->options(collect(AdminResource::ROLES)->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->label()])->all())
                            ->descriptions([
                                UserRole::Admin->value => __('Her şey: para hareketleri, raporlar ve yönetim kullanıcıları.'),
                                UserRole::Support->value => __('Siparişler, iadeler, müşteriler ve gelen kutusu; iptal, para iadesi ve puan düzeltme hariç.'),
                                UserRole::Editor->value => __('Katalog ve içerik; satış, müşteri ve rapor bölümleri kapalı.'),
                            ])
                            ->default(UserRole::Support->value)
                            ->required()
                            ->disabled(fn (?User $record): bool => $record !== null && ($record->is(auth()->user()) || AdminResource::isLastAdministrator($record)))
                            ->helperText(fn (?User $record): ?string => $record !== null && ($record->is(auth()->user()) || AdminResource::isLastAdministrator($record))
                                ? __('Kendi rolünüzü ya da son yöneticinin rolünü değiştiremezsiniz.')
                                : null),
                    ]),
                Section::make(__('Parola'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->description(fn (string $operation): ?string => $operation === 'edit' ? __('Boş bırakılırsa parola değişmez.') : null)
                    ->schema([
                        TextInput::make('password')
                            ->label(__('Parola'))
                            ->password()
                            ->revealable()
                            ->rule(Password::defaults())
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->confirmed()
                            ->autocomplete('new-password'),
                        TextInput::make('password_confirmation')
                            ->label(__('Parola Tekrarı'))
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(false)
                            ->autocomplete('new-password'),
                    ]),
            ]);
    }
}
