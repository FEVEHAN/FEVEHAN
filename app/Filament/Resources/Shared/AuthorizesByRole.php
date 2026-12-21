<?php

namespace App\Filament\Resources\Shared;

use App\Enums\UserRole;
use App\Models\User;
use BackedEnum;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Role-based authorization of the sales, customer, marketing and inbox
 * resources (docs/40-blueprints/security-audit.md › Yetki matrisi).
 *
 * Filament asks the resource for every operation (viewAny, view, create,
 * update, delete, deleteAny …); the resource answers from its own role
 * table instead of a model policy. Model policies here are written for the
 * storefront (a customer may see only their own order), so they must not
 * decide what a panel user may do. Custom actions ask allows('refund').
 * An ability missing from the table is denied.
 */
trait AuthorizesByRole
{
    /**
     * Ability => the roles that have it.
     *
     * @return array<string, list<UserRole>>
     */
    abstract protected static function roleAbilities(): array;

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        return static::allows($action) ? Response::allow() : Response::deny();
    }

    /** Whether the signed-in panel user's role has the ability. */
    public static function allows(string|UnitEnum $ability): bool
    {
        $ability = match (true) {
            $ability instanceof BackedEnum => (string) $ability->value,
            $ability instanceof UnitEnum => $ability->name,
            default => $ability,
        };

        return static::allowsFor(auth()->user(), $ability);
    }

    /** Whether a given person (not necessarily the signed-in one) has the ability: who the bell tells. */
    public static function allowsFor(mixed $user, string $ability): bool
    {
        if (! $user instanceof User || ! $user->is_admin) {
            return false;
        }

        return in_array($user->role, static::roleAbilities()[$ability] ?? [], true);
    }
}
