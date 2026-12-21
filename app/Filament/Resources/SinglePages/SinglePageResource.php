<?php

namespace App\Filament\Resources\SinglePages;

use App\Filament\Resources\ServicePages\ServicePageResource;

/**
 * A page with a menu item of its own under İçerik: the item opens the page's
 * form (the same as İçerik › Hizmet Sayfaları'nınki), there is no list.
 */
abstract class SinglePageResource extends ServicePageResource
{
    abstract public static function key(): string;

    public static function keys(): array
    {
        return [static::key()];
    }

    public static function getModelLabel(): string
    {
        return static::getPluralModelLabel();
    }

    public static function getPages(): array
    {
        $folder = static::class.'\\';

        return [
            'index' => ($folder.'Open')::route('/'),
            'edit' => ($folder.'Edit')::route('/{record}/edit'),
        ];
    }
}
