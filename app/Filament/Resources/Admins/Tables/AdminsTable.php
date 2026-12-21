<?php

namespace App\Filament\Resources\Admins\Tables;

use App\Filament\Resources\Admins\AdminResource;
use App\Filament\Resources\Shared\Display;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AdminsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('full_name')
                    ->label(__('Ad Soyad'))
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['first_name', 'last_name', 'email'])
                    ->sortable(['first_name', 'last_name']),
                TextColumn::make('role')
                    ->label(__('Rol'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('last_login_at')
                    ->label(__('Son Giriş'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->placeholder(__('Hiç giriş yapmadı'))
                    ->toggleable()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(__('Eklenme'))
                    ->formatStateUsing(fn ($state): ?string => Display::date($state))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
            ])
            ->defaultSort('first_name')
            ->filters([
                SelectFilter::make('role')
                    ->label(__('Rol'))
                    ->options(collect(AdminResource::ROLES)->mapWithKeys(fn ($role): array => [$role->value => $role->label()])->all()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
