<?php

namespace App\Filament\Resources\SinglePages;

use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** İçerik › Satış Noktaları (/admin/stockists-page): the shops and the page's words. */
class StockistsPageResource extends SinglePageResource
{
    protected static ?string $slug = 'stockists-page';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?int $navigationSort = 5;

    public static function key(): string
    {
        return 'stockists';
    }

    public static function getPluralModelLabel(): string
    {
        return __('Satış Noktaları');
    }
}
