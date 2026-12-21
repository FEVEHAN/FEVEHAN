<?php

namespace App\Filament\Resources\KvkkRequests;

use App\Enums\RequestStatus;
use App\Filament\Resources\KvkkRequests\Pages\ListKvkkRequests;
use App\Filament\Resources\KvkkRequests\Pages\ViewKvkkRequest;
use App\Filament\Resources\KvkkRequests\Schemas\KvkkRequestInfolist;
use App\Filament\Resources\KvkkRequests\Tables\KvkkRequestsTable;
use App\Filament\Resources\Shared\AdminNotesRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\KvkkRequest;
use BackedEnum;
use Closure;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Data subject applications under KVKK art. 11 (KVKK-2026-000027): a legal
 * record answered within 30 days (due_at). Never created, edited or
 * deleted here; the national id is for the administrator only.
 * docs/40-blueprints/kvkk-requests.md
 */
class KvkkRequestResource extends Resource
{
    use AuthorizesByRole;

    /** Statuses that still need an answer. */
    public const OPEN = [RequestStatus::Received, RequestStatus::InProgress];

    protected static ?string $model = KvkkRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $recordRouteKeyName = 'number';

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
            'changeStatus' => PanelRoles::STAFF,
            'revealIdentity' => PanelRoles::ADMIN,
            'downloadAttachments' => PanelRoles::ADMIN,
            'viewIpAddress' => PanelRoles::ADMIN,
        ];
    }

    public static function getModelLabel(): string
    {
        return __('KVKK Başvurusu');
    }

    public static function getPluralModelLabel(): string
    {
        return __('KVKK Başvuruları');
    }

    public static function getNavigationLabel(): string
    {
        return __('KVKK Başvuruları');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Destek');
    }

    public static function getNavigationBadge(): ?string
    {
        $open = static::openQuery()->count();

        return $open > 0 ? number_text($open) : null;
    }

    /** Red when an open application is past its legal deadline. */
    public static function getNavigationBadgeColor(): ?string
    {
        return static::openQuery()->whereDate('due_at', '<', today())->exists() ? 'danger' : 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Yanıt bekleyen başvurular');
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'email', 'name'];
    }

    /** The number is lower case in the address and upper case in the table. */
    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        return parent::resolveRecordRouteBinding(strtoupper((string) $key), $modifyQuery);
    }

    /** @return Builder<KvkkRequest> */
    public static function openQuery(): Builder
    {
        return KvkkRequest::query()->whereIn('status', self::OPEN);
    }

    /**
     * Whole days left to the legal deadline (negative when past); null for
     * an answered or closed application.
     */
    public static function daysLeft(KvkkRequest $request): ?int
    {
        if (! in_array($request->status, self::OPEN, true) || $request->due_at === null) {
            return null;
        }

        return (int) today()->diffInDays($request->due_at->copy()->startOfDay(), false);
    }

    public static function deadlineLabel(KvkkRequest $request): ?string
    {
        $days = static::daysLeft($request);

        return match (true) {
            $days === null => null,
            $days < 0 => __('Süre Geçti'),
            $days === 0 => __('Bugün Son Gün'),
            default => trans_choice(':count Gün Kaldı', $days, ['count' => $days]),
        };
    }

    public static function deadlineColor(KvkkRequest $request): string
    {
        $days = static::daysLeft($request);

        return match (true) {
            $days === null => 'gray',
            $days < 0 => 'danger',
            $days <= 7 => 'warning',
            default => 'gray',
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return KvkkRequestInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return KvkkRequestsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            AdminNotesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKvkkRequests::route('/'),
            'view' => ViewKvkkRequest::route('/{record}'),
        ];
    }
}
