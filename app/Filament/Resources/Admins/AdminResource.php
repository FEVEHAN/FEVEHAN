<?php

namespace App\Filament\Resources\Admins;

use App\Enums\UserRole;
use App\Filament\Resources\Admins\Pages\CreateAdmin;
use App\Filament\Resources\Admins\Pages\EditAdmin;
use App\Filament\Resources\Admins\Pages\ListAdmins;
use App\Filament\Resources\Admins\Schemas\AdminForm;
use App\Filament\Resources\Admins\Tables\AdminsTable;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * The panel's own users and their roles (docs/40-blueprints/admins.md).
 * Only the administrator manages them; the panel never loses its last
 * administrator.
 */
class AdminResource extends Resource
{
    use AuthorizesByRole {
        getAuthorizationResponse as roleResponse;
    }

    protected static ?string $model = User::class;

    protected static ?string $slug = 'admins';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $recordTitleAttribute = 'full_name';

    protected static ?int $navigationSort = 2;

    /** Roles the panel gives; customer accounts are not made here. */
    public const ROLES = [UserRole::Admin, UserRole::Support, UserRole::Editor];

    public static function getModelLabel(): string
    {
        return __('Yönetim Kullanıcısı');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Yönetim Kullanıcıları');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Ayarlar');
    }

    /** @return Builder<User> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_admin', true);
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['first_name', 'last_name', 'email'];
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var User $record */
        return [__('E-posta') => $record->email];
    }

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::ADMIN,
            'view' => PanelRoles::ADMIN,
            'create' => PanelRoles::ADMIN,
            'update' => PanelRoles::ADMIN,
            'delete' => PanelRoles::ADMIN,
        ];
    }

    /** The role table, and no deleting oneself or the last administrator. */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $response = static::roleResponse($action, $record);
        $ability = $action instanceof UnitEnum ? ($action instanceof BackedEnum ? (string) $action->value : $action->name) : $action;

        if ($response->denied() || ! $record instanceof User || $ability !== 'delete') {
            return $response;
        }

        if ($record->is(auth()->user())) {
            return Response::deny(__('Kendi hesabınızı silemezsiniz.'));
        }

        if (static::isLastAdministrator($record)) {
            return Response::deny(__('Son yönetici silinemez.'));
        }

        return $response;
    }

    /** The form's role (a value or the enum) as a panel role; null when it is none of them. */
    public static function roleFrom(mixed $value): ?UserRole
    {
        $role = $value instanceof UserRole ? $value : UserRole::tryFrom((string) $value);

        return in_array($role, self::ROLES, true) ? $role : null;
    }

    public static function isLastAdministrator(User $user): bool
    {
        return $user->role === UserRole::Admin
            && User::query()->where('is_admin', true)->where('role', UserRole::Admin->value)->whereKeyNot($user->getKey())->doesntExist();
    }

    public static function form(Schema $schema): Schema
    {
        return AdminForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AdminsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAdmins::route('/'),
            'create' => CreateAdmin::route('/create'),
            'edit' => EditAdmin::route('/{record}/edit'),
        ];
    }
}
