<?php

namespace App\Filament\Resources\Coupons;

use App\Enums\CouponType;
use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Resources\Coupons\Pages\EditCoupon;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Filament\Resources\Coupons\Pages\ViewCoupon;
use App\Filament\Resources\Coupons\RelationManagers\RedemptionsRelationManager;
use App\Filament\Resources\Coupons\Schemas\CouponForm;
use App\Filament\Resources\Coupons\Schemas\CouponInfolist;
use App\Filament\Resources\Coupons\Tables\CouponsTable;
use App\Filament\Resources\Shared\ActivityRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\HasTrash;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\Coupon;
use App\Support\Format;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Discount codes: public campaign codes and personal ones
 * (docs/40-blueprints/coupons.md). Amounts are kuruş on the model and lira
 * in the form.
 */
class CouponResource extends Resource
{
    use AuthorizesByRole {
        getAuthorizationResponse as roleAuthorizationResponse;
    }
    use HasTrash;

    protected static ?string $model = Coupon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('Kupon');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kuponlar');
    }

    public static function getNavigationLabel(): string
    {
        return __('Kuponlar');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Pazarlama');
    }

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
            'create' => PanelRoles::ADMIN,
            'update' => PanelRoles::ADMIN,
            'delete' => PanelRoles::ADMIN,
            'deleteAny' => PanelRoles::ADMIN,
            'restore' => PanelRoles::ADMIN,
            'restoreAny' => PanelRoles::ADMIN,
            'forceDelete' => PanelRoles::ADMIN,
            'forceDeleteAny' => PanelRoles::ADMIN,
            'assign' => PanelRoles::ADMIN,
            'export' => PanelRoles::ADMIN,
            'toggle' => PanelRoles::ADMIN,
        ];
    }

    /** Only a coupon nobody has used may go: a used one is part of the orders' history. */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        if ($action === 'delete' && $record instanceof Coupon && self::isUsed($record)) {
            return Response::deny(__('Kullanılmış kupon silinemez; pasifleştirin.'));
        }

        return static::roleAuthorizationResponse($action, $record);
    }

    /** Used now or ever (a cancelled order reverts the count, not the record); the table preloads redemptions_exists. */
    private static function isUsed(Coupon $coupon): bool
    {
        if ($coupon->used_count > 0) {
            return true;
        }

        $attributes = $coupon->getAttributes();

        return array_key_exists('redemptions_exists', $attributes)
            ? (bool) $attributes['redemptions_exists']
            : $coupon->redemptions()->exists();
    }

    /** "%15", "300,00 TL", "Ücretsiz Kargo". */
    public static function valueText(Coupon $coupon): string
    {
        return match ($coupon->type) {
            CouponType::Percent => Format::percent($coupon->value),
            CouponType::Amount => money($coupon->value),
            CouponType::FreeShipping => __('Ücretsiz Kargo'),
        };
    }

    public static function form(Schema $schema): Schema
    {
        return CouponForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CouponInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CouponsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RedemptionsRelationManager::class,
            ActivityRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCoupons::route('/'),
            'create' => CreateCoupon::route('/create'),
            'view' => ViewCoupon::route('/{record}'),
            'edit' => EditCoupon::route('/{record}/edit'),
        ];
    }
}
