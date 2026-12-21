<?php

namespace App\Filament\Resources\SinglePages;

use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** İçerik › Yardım Merkezi (/admin/help-page). */
class HelpPageResource extends SinglePageResource
{
    protected static ?string $slug = 'help-page';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static ?int $navigationSort = 5;

    public static function key(): string
    {
        return 'help';
    }

    public static function getPluralModelLabel(): string
    {
        return __('Yardım Merkezi');
    }
}
