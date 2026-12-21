<?php

namespace App\Filament\Resources\SinglePages;

use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** İçerik › Kariyer (/admin/careers-page). */
class CareersPageResource extends SinglePageResource
{
    protected static ?string $slug = 'careers-page';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static ?int $navigationSort = 5;

    public static function key(): string
    {
        return 'careers';
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kariyer');
    }
}
