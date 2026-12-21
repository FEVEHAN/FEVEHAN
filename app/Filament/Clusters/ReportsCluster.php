<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Raporlar: the four reports under one menu item, listed beside the report
 * (/admin/reports/sales, …). The reports keep their addresses.
 */
class ReportsCluster extends Cluster
{
    protected static ?string $slug = 'reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 1;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function getNavigationLabel(): string
    {
        return __('Raporlar');
    }

    public static function getClusterBreadcrumb(): ?string
    {
        return __('Raporlar');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('Raporlar');
    }
}
