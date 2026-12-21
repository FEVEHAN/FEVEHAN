<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Ayarlar: the settings pages under one menu item, with the pages listed
 * beside the form (/admin/settings/store, …). The pages keep their
 * addresses; only the menu has one entry instead of eight.
 */
class SettingsCluster extends Cluster
{
    protected static ?string $slug = 'settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 1;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Start;

    public static function getNavigationLabel(): string
    {
        return __('Ayarlar');
    }

    public static function getClusterBreadcrumb(): ?string
    {
        return __('Ayarlar');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('Ayarlar');
    }
}
