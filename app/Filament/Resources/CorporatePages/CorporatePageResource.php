<?php

namespace App\Filament\Resources\CorporatePages;

use App\Filament\Resources\CorporatePages\Pages\EditCorporatePage;
use App\Filament\Resources\CorporatePages\Pages\ListCorporatePages;
use App\Filament\Resources\ServicePages\ServicePageResource;
use App\Models\Page;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/**
 * İçerik › Kurumsal Sayfalar (/admin/corporate-pages): the service pages
 * about the company (Page::CORPORATE), with the same list and form as
 * İçerik › Hizmet Sayfaları.
 */
class CorporatePageResource extends ServicePageResource
{
    protected static ?string $slug = 'corporate-pages';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    public static function keys(): array
    {
        return Page::CORPORATE;
    }

    public static function getModelLabel(): string
    {
        return __('Kurumsal Sayfa');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kurumsal Sayfalar');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCorporatePages::route('/'),
            'edit' => EditCorporatePage::route('/{record}/edit'),
        ];
    }
}
