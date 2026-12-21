<?php

namespace App\Filament\Resources\SinglePages;

use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** İçerik › Sıkça Sorulan Sorular (/admin/faq-page). */
class FaqPageResource extends SinglePageResource
{
    protected static ?string $slug = 'faq-page';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static ?int $navigationSort = 5;

    public static function key(): string
    {
        return 'faq';
    }

    public static function getPluralModelLabel(): string
    {
        return __('Sıkça Sorulan Sorular');
    }
}
