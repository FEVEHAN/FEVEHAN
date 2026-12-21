<?php

namespace App\Filament\Resources\Newsletters;

use App\Filament\Resources\Newsletters\Pages\CreateNewsletter;
use App\Filament\Resources\Newsletters\Pages\EditNewsletter;
use App\Filament\Resources\Newsletters\Pages\ListNewsletters;
use App\Filament\Resources\Newsletters\Pages\ViewNewsletter;
use App\Filament\Resources\Newsletters\RelationManagers\RecipientsRelationManager;
use App\Filament\Resources\Newsletters\Schemas\NewsletterForm;
use App\Filament\Resources\Newsletters\Schemas\NewsletterInfolist;
use App\Filament\Resources\Newsletters\Tables\NewslettersTable;
use App\Filament\Resources\Shared\ActivityRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Support\CatalogRoles;
use App\Models\Newsletter;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Pazarlama › Bültenler: write a newsletter, look at it, send a trial, then
 * send it now or at a set time (App\Domain\Newsletter). The editor writes;
 * only the administrator sends. Only a draft can be edited or deleted.
 */
class NewsletterResource extends Resource
{
    use AuthorizesByRole {
        getAuthorizationResponse as private roleResponse;
    }

    protected static ?string $model = Newsletter::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static ?string $recordTitleAttribute = 'subject';

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('Bülten');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Bültenler');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Pazarlama');
    }

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => CatalogRoles::EDITORS,
            'view' => CatalogRoles::EDITORS,
            'create' => CatalogRoles::EDITORS,
            'update' => CatalogRoles::EDITORS,
            'send' => CatalogRoles::ADMIN,
            'delete' => CatalogRoles::ADMIN,
        ];
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        if (in_array($action, ['update', 'delete'], true) && $record instanceof Newsletter && ! $record->isDraft()) {
            return Response::deny();
        }

        return static::roleResponse($action, $record);
    }

    public static function form(Schema $schema): Schema
    {
        return NewsletterForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return NewsletterInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return NewslettersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RecipientsRelationManager::class,
            ActivityRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNewsletters::route('/'),
            'create' => CreateNewsletter::route('/create'),
            'view' => ViewNewsletter::route('/{record}'),
            'edit' => EditNewsletter::route('/{record}/edit'),
        ];
    }
}
