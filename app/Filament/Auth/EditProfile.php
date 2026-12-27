<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;

/**
 * The panel profile: accounts keep the first and the last name apart, so the
 * single "name" field of the stock page would neither load nor save.
 */
class EditProfile extends BaseEditProfile
{
    protected function getNameFormComponent(): Component
    {
        return Grid::make(['default' => 1, 'sm' => 2])
            ->schema([
                TextInput::make('first_name')->label(__('Ad'))->required()->maxLength(60)->autofocus(),
                TextInput::make('last_name')->label(__('Soyad'))->required()->maxLength(60),
            ]);
    }
}
