<?php

namespace App\Filament\Support;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Who works on the catalog, the content and the settings
 * (docs/40-blueprints/catalog-content-settings.md › Yetki). The editor
 * writes the catalog and the content; the support team also answers and
 * moderates reviews and questions; deleting and the settings are the
 * administrator's.
 */
final class CatalogRoles
{
    public const ADMIN = [UserRole::Admin];

    /** Products, categories, scents, notes, the blog, pages, campaigns, stock. */
    public const EDITORS = [UserRole::Admin, UserRole::Editor];

    /** Reviews and product questions. */
    public const MODERATORS = [UserRole::Admin, UserRole::Editor, UserRole::Support];

    /**
     * The ability table of a catalog or content resource.
     *
     * @return array<string, list<UserRole>>
     */
    public static function editable(): array
    {
        return [
            'viewAny' => self::EDITORS,
            'view' => self::EDITORS,
            'create' => self::EDITORS,
            'update' => self::EDITORS,
            'reorder' => self::EDITORS,
            'delete' => self::ADMIN,
            'deleteAny' => self::ADMIN,
            'restore' => self::ADMIN,
            'restoreAny' => self::ADMIN,
            'forceDelete' => self::ADMIN,
            'forceDeleteAny' => self::ADMIN,
        ];
    }

    /**
     * The ability table of a moderated resource (reviews, questions).
     *
     * @return array<string, list<UserRole>>
     */
    public static function moderated(): array
    {
        return [
            'viewAny' => self::MODERATORS,
            'view' => self::MODERATORS,
            'update' => self::MODERATORS,
            'moderate' => self::MODERATORS,
            'delete' => self::ADMIN,
            'deleteAny' => self::ADMIN,
        ];
    }

    /**
     * Whether the signed-in panel user has one of the roles.
     *
     * @param  list<UserRole>  $roles
     */
    public static function has(array $roles): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_admin && in_array($user->role, $roles, true);
    }
}
