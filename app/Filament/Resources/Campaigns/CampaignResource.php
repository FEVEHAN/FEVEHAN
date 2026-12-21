<?php

namespace App\Filament\Resources\Campaigns;

use App\Filament\Resources\Campaigns\Pages\CreateCampaign;
use App\Filament\Resources\Campaigns\Pages\EditCampaign;
use App\Filament\Resources\Campaigns\Pages\ListCampaigns;
use App\Filament\Resources\Campaigns\Pages\ViewCampaign;
use App\Filament\Resources\Campaigns\Schemas\CampaignForm;
use App\Filament\Resources\Campaigns\Schemas\CampaignInfolist;
use App\Filament\Resources\Campaigns\Tables\CampaignsTable;
use App\Filament\Resources\Shared\ActivityRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\HasTrash;
use App\Filament\Resources\Shared\SearchesBySlug;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\ResolvesRecordsBySlug;
use App\Models\Campaign;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * Campaigns (docs/40-blueprints/campaigns.md): the campaign pages
 * (/kampanyalar/<slug>/) with their dates, coupon and call to action.
 */
class CampaignResource extends Resource
{
    use AuthorizesByRole, HasTrash, ResolvesRecordsBySlug, SearchesBySlug;

    protected static ?string $model = Campaign::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('Kampanya');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kampanyalar');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Pazarlama');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Campaign ? (string) $record->translate('name', 'tr') : static::getModelLabel();
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::editable();
    }

    public static function form(Schema $schema): Schema
    {
        return CampaignForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CampaignInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CampaignsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ActivityRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCampaigns::route('/'),
            'create' => CreateCampaign::route('/create'),
            'view' => ViewCampaign::route('/{record}'),
            'edit' => EditCampaign::route('/{record}/edit'),
        ];
    }
}
