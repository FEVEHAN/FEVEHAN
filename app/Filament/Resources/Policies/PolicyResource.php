<?php

namespace App\Filament\Resources\Policies;

use App\Filament\Clusters\SettingsCluster;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Schemas\PageForm;
use App\Filament\Resources\Policies\Pages\CreatePolicy;
use App\Filament\Resources\Policies\Pages\EditPolicy;
use App\Filament\Resources\Policies\Pages\ListPolicies;
use App\Filament\Resources\Policies\Pages\ViewPolicy;
use App\Filament\Resources\Policies\Widgets\AgreementsTable;
use App\Filament\Resources\Policies\Widgets\PoliciesTable;
use App\Models\Page;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ayarlar › Politikalar & Sözleşmeler (/admin/settings/policies): the legal
 * texts, the same records, form and history as the pages (PageResource),
 * listed in two cards: the policies and the agreements (Page::POLICIES,
 * Page::AGREEMENTS).
 */
class PolicyResource extends PageResource
{
    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $slug = 'policies';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = 9;

    public static function getModelLabel(): string
    {
        return __('Metin');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Politikalar & Sözleşmeler');
    }

    public static function getNavigationGroup(): ?string
    {
        return null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('key', Page::legalKeys());
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return static::getEloquentQuery()->whereIn('key', Page::legalKeys());
    }

    public static function form(Schema $schema): Schema
    {
        return PageForm::configure($schema, legal: true);
    }

    public static function getWidgets(): array
    {
        return [PoliciesTable::class, AgreementsTable::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPolicies::route('/'),
            'create' => CreatePolicy::route('/create'),
            'view' => ViewPolicy::route('/{record}'),
            'edit' => EditPolicy::route('/{record}/edit'),
        ];
    }
}
